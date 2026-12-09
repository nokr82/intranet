#!/bin/sh
# =====================================================================
# 회사 메일 서버 1회 설정 (서버에서 프로젝트 최상위 폴더에서 실행, 다시 실행해도 안전)
#   sudo sh docker/mail-setup.sh
#
#  1) 웹메일 자동 로그인 키 : data/config/mail.php + .env MAIL_SSO_KEY (같은 값)
#  2) .env 에 MAIL_MASTER_USER · MAIL_MASTER_PASSWORD · ROUNDCUBE_DB_PASSWORD 등 (없을 때만 추가)
#  3) MariaDB 에 roundcube DB·계정 + intranet_sso_nonce 테이블
#  4) 스왑 2GB (없을 때만)
#  5) mailserver 기동 → 관리자 메일 계정(계정이 하나도 없을 때) · Dovecot 마스터 계정 · DKIM 키 · postmaster/abuse 별칭
#  6) 등록할 DNS 레코드 · cron 줄 출력
#
# 비밀번호는 화면에 출력하지 않음 (.env 에만 저장). 화면에 나오는 것은 DNS 에 올릴 DKIM 공개키뿐
# 필요 : docker, openssl, root 권한 (data/config/mail.php 소유자 변경, 스왑, 메일서버 설정 파일)
# 환경변수로 바꿀 수 있는 값 : MAIL_DOMAIN(devhong.shop) MAIL_HOST(mail.MAIL_DOMAIN) MAIL_IP(54.116.246.201)
#                              MAIL_ADMIN(hong) INTRANET_HOST(intranet.MAIL_DOMAIN)
#   MAIL_DOMAIN · MAIL_HOST 는 우선순위 : 실행 때 준 환경변수 > .env 값 > 기본값
#   다른 도메인으로 설치 : MAIL_DOMAIN=example.com MAIL_IP=1.2.3.4 MAIL_ADMIN=아이디 sudo -E sh docker/mail-setup.sh
# =====================================================================
set -e
cd "$(dirname "$0")/.."

ENV_FILE=.env
say()  { echo "[mail-setup] $*"; }
die()  { echo "[mail-setup] 오류 : $*" >&2; exit 1; }

# .env 에서 값 읽기 (KEY=값 한 줄, 따옴표 없는 형식). 파일이 없으면 빈 값
env_get() { [ -f "$ENV_FILE" ] && sed -n "s/^$1=//p" "$ENV_FILE" | tail -n 1 || true; }

MAIL_DOMAIN="${MAIL_DOMAIN:-$(env_get MAIL_DOMAIN)}"
MAIL_DOMAIN="${MAIL_DOMAIN:-devhong.shop}"
MAIL_HOST="${MAIL_HOST:-$(env_get MAIL_HOST)}"
MAIL_HOST="${MAIL_HOST:-mail.$MAIL_DOMAIN}"
MAIL_IP="${MAIL_IP:-54.116.246.201}"
MAIL_ADMIN="${MAIL_ADMIN:-hong}"
INTRANET_HOST="${INTRANET_HOST:-intranet.$MAIL_DOMAIN}"
MASTER_USER=rcmaster
MAIL_KEY_FILE=data/config/mail.php
ROUNDCUBE_IP=172.30.0.10

# 도메인·호스트 이름 형식 확인 (설정 파일·명령에 그대로 들어감)
printf '%s' "$MAIL_DOMAIN" | grep -Eqx '[a-z0-9-]+(\.[a-z0-9-]+)+' || die "MAIL_DOMAIN 형식이 이상합니다 : $MAIL_DOMAIN (소문자 도메인)"
printf '%s' "$MAIL_HOST"   | grep -Eqx '[a-z0-9-]+(\.[a-z0-9-]+)+' || die "MAIL_HOST 형식이 이상합니다 : $MAIL_HOST (소문자 도메인)"
# .env 에 이미 다른 도메인이 있으면 중단 (계정·DKIM·인증서가 엇갈리는 것 방지)
for cName in MAIL_DOMAIN MAIL_HOST; do
    cOld="$(env_get "$cName")"
    eval "cNew=\$$cName"
    [ -z "$cOld" ] || [ "$cOld" = "$cNew" ] || die ".env 의 $cName($cOld) 과 지금 값($cNew)이 다릅니다. .env 를 고치거나 같은 값으로 실행하세요"
done
unset cName cOld cNew

# .env 에 KEY 가 없을 때만 추가 (값은 화면에 출력하지 않음)
env_add() {
    if [ -z "$(env_get "$1")" ]; then
        # 기존 마지막 줄에 줄바꿈이 없으면 붙여 써지지 않도록
        [ -s "$ENV_FILE" ] && [ -n "$(tail -c 1 "$ENV_FILE")" ] && echo >> "$ENV_FILE"
        if grep -q "^$1=" "$ENV_FILE"; then
            # "KEY=" 처럼 빈 값으로 있으면 그 줄을 교체
            cTmp="$ENV_FILE.tmp.$$"
            awk -v k="$1" -v v="$2" 'BEGIN{FS=OFS="="} $1==k{print k "=" v; next} {print}' "$ENV_FILE" > "$cTmp"
            cat "$cTmp" > "$ENV_FILE"; rm -f "$cTmp"
        else
            printf '%s=%s\n' "$1" "$2" >> "$ENV_FILE"
        fi
        say ".env 에 $1 추가"
    fi
}

# ---------------------------------------------------------------------
# 0) 사전 확인
# ---------------------------------------------------------------------
[ "$(id -u)" -eq 0 ] || die "root 권한이 필요합니다 : sudo sh docker/mail-setup.sh"
command -v docker  >/dev/null 2>&1 || die "docker 가 없습니다"
command -v openssl >/dev/null 2>&1 || die "openssl 이 없습니다"
[ -f "$ENV_FILE" ] || die ".env 가 없습니다 (cp .env.example .env 후 DB 비밀번호부터 정하기)"
[ -f docker-compose.yml ] || die "프로젝트 최상위 폴더에서 실행하세요"

# 메일서버(SSL_TYPE=letsencrypt)는 인증서가 없으면 시작하지 못함 → certbot 먼저
if [ ! -e "/etc/letsencrypt/live/$MAIL_HOST/fullchain.pem" ]; then
    die "/etc/letsencrypt/live/$MAIL_HOST/ 인증서가 없습니다. 서버 nginx 에 $MAIL_HOST 를 추가하고 certbot 으로 먼저 받으세요 (README)"
fi

mkdir -p data/config data/mail/queue data/mail/mail-data data/mail/mail-state data/mail/mail-logs data/mail/config

# ---------------------------------------------------------------------
# 1) 웹메일 자동 로그인 키 (인트라넷 config/mail.php 와 Roundcube .env MAIL_SSO_KEY 는 반드시 같은 값)
# ---------------------------------------------------------------------
cEnvKey="$(env_get MAIL_SSO_KEY)"
cFileKey=""
if [ -f "$MAIL_KEY_FILE" ]; then
    cFileKey="$(sed -n "s/.*'\([0-9a-f]\{64\}\)'.*/\1/p" "$MAIL_KEY_FILE" | head -n 1)"
    [ -n "$cFileKey" ] || die "$MAIL_KEY_FILE 형식이 이상합니다 (64자 hex 키 아님). 확인 후 다시 실행하세요"
fi

if [ -z "$cFileKey" ]; then
    # 파일이 없으면 : .env 에 키가 있으면 그 값, 없으면 새 키
    if printf '%s' "$cEnvKey" | grep -Eq '^[0-9a-f]{64}$'; then
        cKey="$cEnvKey"
    else
        cKey="$(openssl rand -hex 32)"
    fi
    ( umask 027; printf "<?php return '%s';\n" "$cKey" > "$MAIL_KEY_FILE" )
    say "$MAIL_KEY_FILE 생성"
else
    cKey="$cFileKey"
fi
# app 컨테이너의 www-data(uid 33)만 읽기
chown 33:33 "$MAIL_KEY_FILE"
chmod 640 "$MAIL_KEY_FILE"

if [ -z "$cEnvKey" ]; then
    env_add MAIL_SSO_KEY "$cKey"
elif [ "$cEnvKey" != "$cKey" ]; then
    die ".env 의 MAIL_SSO_KEY 와 $MAIL_KEY_FILE 의 키가 다릅니다. 둘 중 하나로 맞춘 뒤 다시 실행하세요"
fi
unset cKey cEnvKey cFileKey

# ---------------------------------------------------------------------
# 2) .env 메일 설정 (없을 때만 추가 → 다시 실행해도 비밀번호가 바뀌지 않음)
# ---------------------------------------------------------------------
env_add MAIL_DOMAIN "$MAIL_DOMAIN"
env_add MAIL_HOST "$MAIL_HOST"
env_add INTRANET_URL "https://$INTRANET_HOST"
env_add MAIL_SMTP_MODE master
env_add MAIL_MASTER_USER "$MASTER_USER"
env_add MAIL_MASTER_PASSWORD "$(openssl rand -hex 24)"
env_add ROUNDCUBE_DB_PASSWORD "$(openssl rand -hex 24)"
chmod 600 "$ENV_FILE"

MASTER_USER="$(env_get MAIL_MASTER_USER)"

# SQL·명령에 그대로 넣는 값은 영문·숫자만 허용 (따옴표·특수문자로 인한 SQL 주입·명령 오동작 방지, 값은 출력하지 않음)
for cName in MAIL_MASTER_USER MAIL_MASTER_PASSWORD ROUNDCUBE_DB_PASSWORD; do
    env_get "$cName" | grep -Eqx '[A-Za-z0-9]+' \
        || die ".env 의 $cName 은 영문·숫자만 쓸 수 있습니다 (값을 지운 줄 'KEY=' 로 두고 다시 실행하면 새로 만듦)"
done

# ---------------------------------------------------------------------
# 3) roundcube DB · 계정 · nonce 테이블 (DB root 비밀번호는 db 컨테이너 안의 환경변수로만 사용)
# ---------------------------------------------------------------------
say "db 시작 확인"
docker compose up -d db >/dev/null
nWait=0
until docker compose exec -T db healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; do
    nWait=$((nWait + 1))
    [ "$nWait" -le 60 ] || die "db 가 준비되지 않습니다 (docker compose logs db 확인)"
    sleep 2
done

# intranet_sso_nonce : 플러그인의 1회용 토큰 기록. 이름·컬럼은 플러그인 쿼리와 동일 (table_prefix 없음)
#   cNonce = 토큰 랜덤값(32자 hex). 기본키 → 같은 토큰의 두 번째 INSERT 실패 = 재사용 거부
#   nExpire = 토큰 만료시각(unix time). 지난 행은 플러그인이 지움
# 비밀번호는 stdin(SQL)·MYSQL_PWD 환경변수로만 전달 → 명령줄(ps)·화면에 나오지 않음. 값은 위에서 영문·숫자만 확인
{
    cRcPw="$(env_get ROUNDCUBE_DB_PASSWORD)"
    printf '%s\n' \
        "CREATE DATABASE IF NOT EXISTS roundcube CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" \
        "CREATE USER IF NOT EXISTS 'roundcube'@'%' IDENTIFIED BY '$cRcPw';" \
        "ALTER USER 'roundcube'@'%' IDENTIFIED BY '$cRcPw';" \
        "GRANT ALL PRIVILEGES ON roundcube.* TO 'roundcube'@'%';" \
        "FLUSH PRIVILEGES;" \
        "CREATE TABLE IF NOT EXISTS roundcube.intranet_sso_nonce (" \
        "  cNonce  CHAR(32)     NOT NULL," \
        "  nExpire INT UNSIGNED NOT NULL," \
        "  PRIMARY KEY (cNonce)," \
        "  KEY idx_nExpire (nExpire)" \
        ") ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;"
} | docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot' \
    || die "roundcube DB 설정 실패 (docker compose logs db 확인)"
say "roundcube DB · 계정 · intranet_sso_nonce 테이블 준비 완료"

# ---------------------------------------------------------------------
# 4) 스왑 2GB (2GB 메모리 서버에서 메일서버를 함께 돌리기 위해)
# ---------------------------------------------------------------------
if [ -n "$(swapon --show --noheadings 2>/dev/null)" ]; then
    say "스왑이 이미 있음 → 건너뜀"
else
    if [ ! -f /swapfile ]; then
        fallocate -l 2G /swapfile 2>/dev/null || dd if=/dev/zero of=/swapfile bs=1M count=2048 status=none
        chmod 600 /swapfile
        mkswap /swapfile >/dev/null
    fi
    swapon /swapfile
    grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
    say "스왑 2GB (/swapfile) 사용 시작, /etc/fstab 등록"
fi

# ---------------------------------------------------------------------
# 5) 메일서버 : 기동 → 계정·마스터·DKIM·별칭
# ---------------------------------------------------------------------
say "mailserver 시작"
docker compose --profile mail up -d mailserver >/dev/null

nWait=0
until docker exec mailserver true >/dev/null 2>&1; do
    nWait=$((nWait + 1))
    [ "$nWait" -le 30 ] || die "mailserver 컨테이너가 뜨지 않습니다 (docker compose logs mailserver 확인)"
    sleep 2
done

cAccounts=data/mail/config/postfix-accounts.cf
cAdmin="$MAIL_ADMIN@$MAIL_DOMAIN"
bChanged=0

# Dovecot 은 메일 계정이 하나도 없으면 시작하지 않음 (약 2분 기다리다 종료) → 비어 있으면 관리자 계정을 먼저 만듦
# 비밀번호는 랜덤(아무도 모름) : 관리자도 인트라넷 → 메일 메뉴로 들어감
if [ ! -s "$cAccounts" ]; then
    cPw="$(openssl rand -hex 24)"
    DMS_PW="$cPw" docker exec -e DMS_PW mailserver sh -c 'setup email add "$1" "$DMS_PW"' sh "$cAdmin" \
        || die "관리자 메일 계정 생성 실패 ($cAdmin)"
    unset cPw
    docker exec mailserver setup quota set "$cAdmin" 5G || say "경고 : $cAdmin 쿼터 설정 실패"
    say "관리자 메일 계정 생성 : $cAdmin (5G)"
fi

# 메일 데몬이 모두 뜰 때까지 대기 (최대 약 3분)
nWait=0
until docker exec mailserver sh -c 'supervisorctl status postfix dovecot 2>/dev/null | grep -c RUNNING | grep -qx 2'; do
    nWait=$((nWait + 1))
    [ "$nWait" -le 90 ] || die "postfix·dovecot 이 시작되지 않습니다 (docker compose logs mailserver 확인)"
    sleep 2
done
say "mailserver 준비 완료"

# Dovecot 마스터 계정 (Roundcube 대리 로그인용) : 없으면 add, 있으면 .env 비밀번호로 update (항상 .env 와 같게)
cMasterPw="$(env_get MAIL_MASTER_PASSWORD)"
if docker exec mailserver setup dovecot-master list 2>/dev/null | grep -Eq "(^|[^a-z0-9._-])$MASTER_USER([^a-z0-9._-]|$)"; then
    cAct=update
else
    cAct=add
    bChanged=1
fi
# 비밀번호는 환경변수(-e 이름만)로 컨테이너에 넘김 → 호스트 docker 명령줄(ps)·화면에 안 나옴
DMS_PW="$cMasterPw" docker exec -e DMS_PW mailserver sh -c 'setup dovecot-master "$1" "$2" "$DMS_PW"' sh "$cAct" "$MASTER_USER" >/dev/null \
    || die "Dovecot 마스터 계정 $cAct 실패"
unset cMasterPw
say "Dovecot 마스터 계정 $cAct : $MASTER_USER"

# DKIM 키 (Rspamd, 선택자 mail) : 이미 있으면 만들지 않음 (다시 만들면 DNS 를 바꿔야 함)
cDkimGlob="/tmp/docker-mailserver/rspamd/dkim/*-mail-$MAIL_DOMAIN.public.dns.txt"
if docker exec mailserver sh -c "ls $cDkimGlob >/dev/null 2>&1"; then
    say "DKIM 키가 이미 있음 → 건너뜀"
else
    docker exec mailserver setup config dkim domain "$MAIL_DOMAIN" >/dev/null || die "DKIM 키 생성 실패"
    bChanged=1
    say "DKIM 키 생성 ($MAIL_DOMAIN, 선택자 mail)"
fi

# postmaster@ · abuse@ → 관리자 메일함
cAliases="$(docker exec mailserver setup alias list 2>/dev/null || true)"
for cLocal in postmaster abuse; do
    if printf '%s\n' "$cAliases" | grep -q "$cLocal@$MAIL_DOMAIN"; then
        say "별칭 $cLocal@$MAIL_DOMAIN 이미 있음"
    else
        docker exec mailserver setup alias add "$cLocal@$MAIL_DOMAIN" "$cAdmin" || say "경고 : 별칭 $cLocal@ 추가 실패"
        say "별칭 $cLocal@$MAIL_DOMAIN → $cAdmin"
    fi
done

# 마스터 계정·DKIM 을 새로 만들었으면 다시 시작해서 Dovecot·Rspamd 가 확실히 읽게 함
if [ "$bChanged" -eq 1 ]; then
    say "mailserver 다시 시작 (새 마스터 계정·DKIM 적용)"
    docker compose --profile mail restart mailserver >/dev/null
fi

# ---------------------------------------------------------------------
# 6) 안내 : DNS 레코드 · 다음 할 일
# ---------------------------------------------------------------------
cDkim="$(docker exec mailserver sh -c "cat $cDkimGlob" 2>/dev/null || true)"
cRoot="$(pwd)"

cat <<EOF

======================================================================
 DNS 레코드 (도메인 구매처 DNS 관리에서 등록)
======================================================================
 A    $INTRANET_HOST          $MAIL_IP
 A    $MAIL_HOST           $MAIL_IP
 MX   $MAIL_DOMAIN                 $MAIL_HOST  (우선순위 10)
 TXT  $MAIL_DOMAIN                 "v=spf1 mx -all"
        (Brevo 중계로 보낼 때는 "v=spf1 mx include:spf.brevo.com -all")
 TXT  _dmarc.$MAIL_DOMAIN          "v=DMARC1; p=quarantine; rua=mailto:postmaster@$MAIL_DOMAIN"
 TXT  mail._domainkey.$MAIL_DOMAIN  아래 DKIM 값 ("v=DKIM1; ..." 부분, 따옴표로 나뉜 조각은 이어 붙여서)
----------------------------------------------------------------------
$cDkim
----------------------------------------------------------------------
 역방향 DNS(PTR) : $MAIL_IP → $MAIL_HOST  (AWS 25번 발송 제한 해제 신청 때 함께 요청)

======================================================================
 다음 할 일
======================================================================
 1) 웹메일까지 시작 :  docker compose --profile mail up -d
 2) root cron 등록 (sudo crontab -e) :
    * * * * * cd $cRoot && sh docker/mail-queue.sh >> data/mail/mail-logs/queue.log 2>&1
 3) 인트라넷 관리자 > 설정 : 메일 사용 Y, 메일 도메인 $MAIL_DOMAIN, 웹메일 주소 https://$MAIL_HOST
    → "메일 계정 일괄 생성"
======================================================================
EOF
