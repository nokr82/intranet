#!/bin/sh
# =====================================================================
# docker-mailserver 사용자 패치 : 컨테이너가 시작될 때마다 메일 데몬 실행 직전에 1번 실행됨
#   (compose 에서 /tmp/docker-mailserver/user-patches.sh 로 읽기 전용 연결)
#  1) Dovecot 마스터 로그인은 Roundcube 컨테이너(172.30.0.10)에서만 허용
#  2) Fail2ban 이 Roundcube 컨테이너를 차단하지 않도록 예외 (모든 웹메일 접속이 이 IP 에서 옴)
#  3) MAIL_SMTP_MODE=internal 일 때만 : Roundcube IP 하나를 무인증 발송 허용 (mynetworks)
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
