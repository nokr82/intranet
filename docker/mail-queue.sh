#!/bin/sh
# 메일 계정 요청 큐 처리 (호스트 cron 에서 실행)
#  - add : 계정 생성 + 5G 쿼터
#  - del : 계정 파일에서 해당 줄만 제거 (메일함 데이터는 보존. setup email del 은 절대 쓰지 않는다)
# 환경변수 : QUEUE_DIR, ACCOUNTS_FILE, MAIL_DOMAIN, DMS
QUEUE_DIR="${QUEUE_DIR:-./mailqueue}"
ACCOUNTS_FILE="${ACCOUNTS_FILE:-./data/mail/config/postfix-accounts.cf}"
MAIL_DOMAIN="${MAIL_DOMAIN:-devhong.shop}"
DMS="${DMS:-docker exec mailserver setup}"

log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*"; }

[ -d "$QUEUE_DIR" ] || { log "큐 폴더 없음: $QUEUE_DIR"; exit 1; }

# 동시 실행 방지 (flock 이 없는 환경 - 예: 로컬 Git Bash - 에서는 잠금 없이 진행)
if command -v flock >/dev/null 2>&1; then
    exec 9>"$QUEUE_DIR/.lock"
    flock -n 9 || { log "이미 실행 중"; exit 0; }
fi

mkdir -p "$QUEUE_DIR/failed"

# 파일을 failed/ 로 옮긴다
fail() {
    log "실패($2): $1"
    mv -f "$1" "$QUEUE_DIR/failed/$(basename "$1")"
}

# 계정 파일에 주소가 이미 있는가 (고정 문자열 비교)
has_account() {
    [ -f "$ACCOUNTS_FILE" ] && awk -F'|' -v e="$1" '$1==e{f=1} END{exit f?0:1}' "$ACCOUNTS_FILE"
}

for cFile in "$QUEUE_DIR"/*.json; do
    [ -f "$cFile" ] || continue
    [ -L "$cFile" ] && { fail "$cFile" "심볼릭 링크"; continue; }

    # 크기 제한 후 읽기 (정상 요청은 100바이트 안팎)
    cBody="$(head -c 1024 "$cFile" | tr -d '\r')"
    case "$cBody" in
        *'
'*) fail "$cFile" "여러 줄"; continue ;;
    esac

    # writer 가 만든 형식과 정확히 일치하는 것만 통과 (임의 JSON 파싱 안 함)
    cAction="$(printf '%s' "$cBody" | sed -n 's/^{"action":"\(add\|del\)","email":"[^"\]*"}$/\1/p')"
    cEmail="$(printf '%s' "$cBody" | sed -n 's/^{"action":"[a-z]*","email":"\([^"\]*\)"}$/\1/p')"
    if [ -z "$cAction" ] || [ -z "$cEmail" ]; then fail "$cFile" "형식 오류"; continue; fi

    # 주소 검증 : 앞부분 규칙 + 우리 도메인만 (경로 이동·타 도메인 차단)
    cLocal="${cEmail%@*}"
    if [ "$cEmail" != "$cLocal@$MAIL_DOMAIN" ] \
       || ! printf '%s' "$cEmail" | grep -Eq '^[a-z0-9_]+(\.[a-z0-9_]+)*@[A-Za-z0-9.-]+$' \
       || [ "${#cLocal}" -lt 3 ] || [ "${#cLocal}" -gt 30 ]; then
        fail "$cFile" "주소 규칙 위반"; continue
    fi

    if [ "$cAction" = "add" ]; then
        if has_account "$cEmail"; then
            log "이미 있는 계정: $cEmail"
        else
            cPw="$(openssl rand -hex 24)"
            if [ -z "$cPw" ] || ! $DMS email add "$cEmail" "$cPw"; then
                has_account "$cEmail" || { fail "$cFile" "계정 생성 실패"; continue; }
            fi
        fi
        if ! $DMS quota set "$cEmail" 5G; then fail "$cFile" "쿼터 설정 실패"; continue; fi
        log "추가 완료: $cEmail"
    else
        if [ -f "$ACCOUNTS_FILE" ]; then
            cTmp="$ACCOUNTS_FILE.tmp.$$"
            # cp -p 로 권한·소유자 유지 후 내용만 교체, 해당 주소 줄만 제거
            if cp -p "$ACCOUNTS_FILE" "$cTmp" \
               && awk -F'|' -v e="$cEmail" '$1!=e' "$ACCOUNTS_FILE" > "$cTmp" \
               && mv -f "$cTmp" "$ACCOUNTS_FILE"; then
                log "사용 중지(계정 줄 제거, 메일함 보존): $cEmail"
            else
                rm -f "$cTmp"; fail "$cFile" "계정 파일 갱신 실패"; continue
            fi
        else
            log "계정 파일 없음, 건너뜀: $cEmail"
        fi
    fi
    rm -f "$cFile"
done
exit 0
