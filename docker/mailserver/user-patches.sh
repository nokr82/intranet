#!/bin/sh
# =====================================================================
# docker-mailserver 사용자 패치 : 컨테이너가 시작될 때마다 메일 데몬 실행 직전에 1번 실행됨
#   (compose 에서 /tmp/docker-mailserver/user-patches.sh 로 읽기 전용 연결)
#  1) Dovecot 마스터 로그인은 Roundcube 컨테이너(172.30.0.10)에서만 허용
#  2) Fail2ban 이 Roundcube 컨테이너를 차단하지 않도록 예외 (모든 웹메일 접속이 이 IP 에서 옴)
#  3) MAIL_SMTP_MODE=internal 일 때만 : Roundcube IP 하나를 무인증 발송 허용 (mynetworks)
#  4) Rspamd 발송 한도 : 틀 파일의 __MAIL_DOMAIN__ 을 MAIL_DOMAIN 으로 채워 /etc/rspamd/override.d/ratelimit.conf 작성
# 컨테이너를 다시 만들면 설정 파일이 원래대로 돌아오므로, 매번 "없으면 추가" 방식 (여러 번 실행해도 같은 결과)
# =====================================================================
ROUNDCUBE_IP=172.30.0.10

log() { echo "[user-patches] $*"; }

# ---- 1) Dovecot 마스터 passdb 에 allow_nets ----
# docker-mailserver 의 마스터 passdb 정의 : /etc/dovecot/conf.d/auth-master.inc (구분자 auth_master_user_separator = *)
cMasterInc=/etc/dovecot/conf.d/auth-master.inc
if [ -f "$cMasterInc" ]; then
    if ! grep -q "allow_nets=$ROUNDCUBE_IP/32" "$cMasterInc"; then
        # "master = yes" 줄 다음에 override_fields 줄 추가
        sed -i "s|^\([[:space:]]*\)master = yes.*|&\n\1override_fields = allow_nets=$ROUNDCUBE_IP/32|" "$cMasterInc"
    fi
    if grep -q "allow_nets=$ROUNDCUBE_IP/32" "$cMasterInc"; then
        log "Dovecot 마스터 로그인 허용 주소 : $ROUNDCUBE_IP/32"
    else
        log "경고 : $cMasterInc 에 allow_nets 를 넣지 못함 (master = yes 줄 없음?)"
    fi
else
    log "경고 : $cMasterInc 없음 → 마스터 로그인 IP 제한 미적용"
fi

# ---- 2) Fail2ban 예외 ----
# jail.d/*.local 은 jail.local 보다 나중에 읽힘 → 이 값이 [DEFAULT] ignoreip 최종값 (기본값 127.0.0.1/8 도 함께 유지)
if [ -d /etc/fail2ban/jail.d ]; then
    printf '%s\n' '# user-patches.sh 가 만듦 (Roundcube 컨테이너 예외)' '[DEFAULT]' \
        "ignoreip = 127.0.0.1/8 ::1 $ROUNDCUBE_IP" > /etc/fail2ban/jail.d/zz-intranet.local
    log "Fail2ban 예외 : $ROUNDCUBE_IP"
fi

# ---- 3) 발송 방식 ----
if [ "${MAIL_SMTP_MODE:-master}" = "internal" ]; then
    cNets="$(postconf -h mynetworks)"
    case " $cNets " in
        *" $ROUNDCUBE_IP/32 "*) ;;
        *) postconf -e "mynetworks = $cNets $ROUNDCUBE_IP/32" ;;
    esac
    # Roundcube 가 쓰는 465(submissions) 는 원래 "인증한 사용자만" → mynetworks 도 허용
    postconf -P "submissions/inet/smtpd_client_restrictions=permit_mynetworks,permit_sasl_authenticated,reject"
    postconf -P "submissions/inet/smtpd_relay_restrictions=permit_mynetworks,permit_sasl_authenticated,reject"
    log "발송 방식 internal : $ROUNDCUBE_IP 무인증 발송 허용"
else
    log "발송 방식 master : Roundcube 도 SMTP 인증 필요 (mynetworks 변경 없음)"
fi

# ---- 4) Rspamd 발송 한도 (도메인 채우기) ----
# user-patches 는 메일 데몬보다 먼저 실행되므로 Rspamd 는 처음부터 이 파일을 읽음
cRateTpl=/tmp/intranet/rspamd-ratelimit.conf
cRateOut=/etc/rspamd/override.d/ratelimit.conf
if [ -f "$cRateTpl" ]; then
    mkdir -p /etc/rspamd/override.d
    # 도메인 형식만 허용 (sed 치환·Rspamd 설정 문자열에 그대로 들어가므로)
    if printf '%s' "${MAIL_DOMAIN:-}" | grep -Eqx '[a-z0-9-]+(\.[a-z0-9-]+)+'; then
        sed "s/__MAIL_DOMAIN__/$MAIL_DOMAIN/g" "$cRateTpl" > "$cRateOut"
        log "발송 한도 : 로그인 사용자당 200통/시간, @$MAIL_DOMAIN 발신 주소당 200통/시간"
    else
        # 도메인을 모르면 도메인 한도 줄은 아무 메일에도 맞지 않음 → 로그인 사용자 한도(user)만 적용
        cp "$cRateTpl" "$cRateOut"
        log "경고 : MAIL_DOMAIN 이 없거나 형식이 이상함 → 발신 주소당 한도(own_domain_sender) 미적용"
    fi
else
    log "경고 : $cRateTpl 없음 → 발송 한도 미적용"
fi
