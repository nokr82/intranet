#!/bin/sh
# 메일 계정 요청 큐 처리 (호스트 cron 에서 실행, 프로젝트 루트에서 `sh docker/mail-queue.sh`)
#  - add : 계정 생성 + 5G 쿼터
#  - del : 계정 파일에서 해당 줄만 제거 (메일함 데이터는 보존. setup email del 은 절대 쓰지 않는다)
# 환경변수 : QUEUE_DIR, FAILED_DIR, LOCK_FILE, ACCOUNTS_FILE, MAIL_DOMAIN, DMS, MAX_PER_RUN(한 번에 처리할 최대 개수, 기본 200)
# 위협 모델 : 웹 사용자는 QUEUE_DIR 안에서만 쓸 수 있다. 잠금·실패 폴더는 그 바깥에 둔다.
#             큐 파일을 FIFO 등으로 바꿔 읽기에서 멈추게 하는 것도 막는다 (일반 파일 확인 + 시간 제한 읽기)
# 처리 순서 : 파일 이름 글자순 (인트라넷이 YmdHis_마이크로초_랜덤 으로 만들어 글자순 = 요청 순서)
QUEUE_DIR="${QUEUE_DIR:-./data/mail/queue}"
FAILED_DIR="${FAILED_DIR:-./data/mail/queue-failed}"
LOCK_FILE="${LOCK_FILE:-./data/mail/queue.lock}"
ACCOUNTS_FILE="${ACCOUNTS_FILE:-./data/mail/config/postfix-accounts.cf}"
# 메일 도메인 : 환경변수 > 프로젝트 .env 의 MAIL_DOMAIN (cron 은 프로젝트 루트에서 실행) > 기본값
if [ -z "${MAIL_DOMAIN:-}" ] && [ -f ./.env ]; then
    MAIL_DOMAIN="$(sed -n 's/^MAIL_DOMAIN=//p' ./.env | tail -n 1 | tr -d '\r')"
fi
MAIL_DOMAIN="${MAIL_DOMAIN:-devhong.shop}"
DMS="${DMS:-docker exec mailserver setup}"
MAX_PER_RUN="${MAX_PER_RUN:-200}"
case "$MAX_PER_RUN" in ''|*[!0-9]*|0) MAX_PER_RUN=200 ;; esac

# 글자순 정렬·문자 범위를 로캘과 무관하게 바이트 기준으로
LC_ALL=C
export LC_ALL

# 큐 파일 읽기 : 앞 1025 바이트까지만 (1024 초과 판단용), timeout 이 있으면 5초 제한 (FIFO 등으로 멈추는 것 방지)
if command -v timeout >/dev/null 2>&1; then
    read_head() { timeout 5 head -c 1025 "$1"; }
else
    read_head() { head -c 1025 "$1"; }
fi

log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*"; }

# 로그용 파일명 : 경로 제거 + 제어문자 제거
safe_name() { basename "$1" | tr -d '\000-\037\177'; }

[ -L "$QUEUE_DIR" ] && { log "큐 폴더가 심볼릭 링크라 중단"; exit 1; }
[ -d "$QUEUE_DIR" ] || { log "큐 폴더 없음"; exit 1; }
[ -L "$FAILED_DIR" ] && { log "실패 폴더가 심볼릭 링크라 중단"; exit 1; }
mkdir -p "$FAILED_DIR" || { log "실패 폴더 생성 불가"; exit 1; }
[ -L "$FAILED_DIR" ] && { log "실패 폴더가 심볼릭 링크라 중단"; exit 1; }

# 동시 실행 방지 (flock 이 없는 환경 - 예: 로컬 Git Bash - 에서는 잠금 없이 진행)
if command -v flock >/dev/null 2>&1; then
    [ -L "$LOCK_FILE" ] && { log "잠금 파일이 심볼릭 링크라 중단"; exit 1; }
    mkdir -p "$(dirname "$LOCK_FILE")"
    exec 9>>"$LOCK_FILE"
    flock -n 9 || { log "이미 실행 중"; exit 0; }
fi

# 파일을 실패 폴더로 옮긴다
fail() {
    log "실패($2): $(safe_name "$1")"
    mv -f "$1" "$FAILED_DIR/$(basename "$1")"
}

# 계정 파일에 주소가 이미 있는가 (고정 문자열 비교)
has_account() {
    [ -f "$ACCOUNTS_FILE" ] && awk -F'|' -v e="$1" '$1==e{f=1} END{exit f?0:1}' "$ACCOUNTS_FILE"
}

nDone=0
for cFile in "$QUEUE_DIR"/*.json; do
    # 글롭에 맞는 것이 없으면 패턴 문자열 그대로 들어옴 → 건너뜀 (FIFO 등 일반 파일이 아닌 것은 아래에서 실패 처리)
    [ -e "$cFile" ] || [ -L "$cFile" ] || continue

    # 한 번에 너무 많이 처리하지 않음 (나머지는 다음 cron 실행에서)
    if [ "$nDone" -ge "$MAX_PER_RUN" ]; then
        log "이번 실행 처리 한도($MAX_PER_RUN) 도달, 나머지는 다음 실행에서"
        break
    fi
    nDone=$((nDone+1))

    [ -L "$cFile" ] && { fail "$cFile" "심볼릭 링크"; continue; }
    # 읽기 바로 직전에 일반 파일인지 다시 확인 (FIFO·장치 파일 등으로 바뀐 경우 차단)
    [ -f "$cFile" ] || { fail "$cFile" "일반 파일 아님"; continue; }

    # 크기 제한 후 읽기 (정상 요청은 100바이트 안팎). 시간 초과·읽기 오류도 실패 처리
    if ! cBody="$(read_head "$cFile")"; then fail "$cFile" "읽기 실패"; continue; fi
    if [ "${#cBody}" -gt 1024 ]; then fail "$cFile" "크기 초과"; continue; fi
    cBody="$(printf '%s' "$cBody" | tr -d '\r')"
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
