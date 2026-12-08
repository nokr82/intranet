#!/bin/sh
# =====================================================================
# 컨테이너 시작 스크립트
#  1) 보존 폴더(data/ 에 연결된 곳) 권한 맞추기
#  2) 설치 전이면 설치 토큰 만들어서 로그에 출력
#  3) PHP-FPM 백그라운드 실행 → nginx 포그라운드 실행 (컨테이너 본 프로세스)
# =====================================================================
set -e

APP=/var/www/intranet

# data/ 폴더를 처음 연결하면 root 소유라 PHP(www-data)가 못 씀 → 소유자가 다른 것만 맞춤
# (chown -R 은 첨부가 많아지면 시작이 느려지므로 바뀔 필요가 있는 파일만)
# mailqueue : 메일 계정 요청 큐 (data/mail/queue, 메일 기능을 안 써도 빈 폴더라 무해)
mkdir -p "$APP/config" "$APP/files" "$APP/public/upload" "$APP/mailqueue"
find "$APP/config" "$APP/files" "$APP/public/upload" "$APP/mailqueue" ! -user www-data -exec chown www-data:www-data {} +

# 설치 토큰 : 공개 서버에서 남이 먼저 설치하는 것 방지 (설치가 끝나면 마법사가 지움)
if [ ! -f "$APP/config/installed.lock" ]; then
    if [ ! -s "$APP/config/install.token" ]; then
        head -c 16 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$APP/config/install.token"
        chown www-data:www-data "$APP/config/install.token"
        chmod 640 "$APP/config/install.token"
    fi
    echo "=============================================================="
    echo " 인트라넷 설치 전입니다. 브라우저로 접속해 설치를 진행하세요."
    echo " 설치 토큰 : $(cat "$APP/config/install.token")"
    echo "=============================================================="
fi

# PHP-FPM 이 죽으면 컨테이너도 끝나도록 (재시작 정책으로 다시 뜸)
php-fpm -D

# 종료 신호(docker stop)를 nginx 가 바로 받도록 exec
exec nginx -g 'daemon off;'
