#!/bin/sh
# docker/mail-queue.sh 테스트 : 임시 폴더 + DMS="echo DMS" (실제 docker 사용 안 함)
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
T="$(mktemp -d)"
trap 'rm -rf "$T"' EXIT
nFail=0
ok()  { echo "  PASS  $1"; }
bad() { echo "  FAIL  $1"; nFail=$((nFail+1)); }
cnt() { ls "$1" 2>/dev/null | wc -l | tr -d ' '; }

# 심볼릭 링크가 실제로 만들어지는 환경인가 (Windows Git Bash 는 복사로 대체될 수 있음)
ln -s "$T" "$T/probe" 2>/dev/null
if [ -L "$T/probe" ]; then HAS_LN=1; else HAS_LN=0; fi
rm -f "$T/probe"

# 스크립트 실행 : 사용법 run  (QUEUE_DIR 은 $T/q, 나머지는 $T 아래 고정)
run() {
    QUEUE_DIR="${QUEUE_DIR:-$T/q}" FAILED_DIR="$T/failed" LOCK_FILE="$T/lock/queue.lock" \
    ACCOUNTS_FILE="${ACCOUNTS_FILE:-$T/accounts.cf}" MAIL_DOMAIN=devhong.shop DMS="echo DMS" \
    sh "$ROOT/docker/mail-queue.sh" 2>&1
}
reset() { rm -rf "$T/q" "$T/failed" "$T/lock"; mkdir -p "$T/q"; }

echo "-- 1. 기본 시나리오"
reset
printf '%s\n' 'hong@devhong.shop|{SHA512-CRYPT}x' 'kim@devhong.shop|{SHA512-CRYPT}y' > "$T/accounts.cf"
echo '{"action":"del","email":"hong@devhong.shop"}' > "$T/q/001.json"
echo '{"action":"add","email":"lee@devhong.shop"}' > "$T/q/002.json"
echo '{"action":"add","email":"../x@devhong.shop"}' > "$T/q/003.json"
echo '{"action":"add","email":"evil@gmail.com"}' > "$T/q/004.json"
echo '{"action":"rm","email":"kim@devhong.shop"}' > "$T/q/005.json"
OUT="$(run)"; echo "$OUT"
[ "$(cat "$T/accounts.cf")" = 'kim@devhong.shop|{SHA512-CRYPT}y' ] && ok "계정 파일에 kim 줄만 남음" || bad "계정 파일 내용: $(cat "$T/accounts.cf")"
echo "$OUT" | grep -q 'DMS email add lee@devhong.shop ' && ok "email add 호출" || bad "email add 호출 없음"
echo "$OUT" | grep -q 'DMS quota set lee@devhong.shop 5G' && ok "quota set 호출" || bad "quota set 호출 없음"
echo "$OUT" | grep -q 'email del' && bad "email del 사용 금지" || ok "email del 미사용"
[ "$(cnt "$T/failed")" = 3 ] && ok "failed 3개" || bad "failed 개수"
[ "$(ls "$T"/q/*.json 2>/dev/null | wc -l | tr -d ' ')" = 0 ] && ok "큐 비어 있음" || bad "큐에 json 남음"
[ ! -e "$T/q/failed" ] && [ ! -e "$T/q/.lock" ] && ok "큐 폴더 안에 failed/.lock 안 만듦" || bad "큐 폴더 안에 부산물"

echo "-- 2. 여러 줄 JSON 거부"
reset
printf '{"action":"add",\n"email":"multi@devhong.shop"}\n' > "$T/q/m.json"
OUT="$(run)"
[ "$(cnt "$T/failed")" = 1 ] && ! echo "$OUT" | grep -q 'email add' && ok "여러 줄 거부" || bad "여러 줄 거부 실패"

echo "-- 3. del 때 계정 파일 없음"
reset
echo '{"action":"del","email":"hong@devhong.shop"}' > "$T/q/d.json"
OUT="$(ACCOUNTS_FILE="$T/none.cf" run)"; nRc=$?
echo "$OUT" | grep -q '계정 파일 없음' && [ "$(cnt "$T/failed")" = 0 ] && ok "파일 없음 로그, 충돌 없음" || bad "계정 파일 없음 처리"

echo "-- 4. 정규식 비슷한 주소 del"
reset
printf '%s\n' 'hong@devhong.shop|a' 'h.ng@devhong.shop|b' > "$T/accounts.cf"
echo '{"action":"del","email":"h.ng@devhong.shop"}' > "$T/q/d.json"
run >/dev/null
[ "$(cat "$T/accounts.cf")" = 'hong@devhong.shop|a' ] && ok "h.ng 만 제거" || bad "정확 일치 실패: $(cat "$T/accounts.cf")"

echo "-- 5. 남은 .tmp 파일 무시"
reset
echo 'partial' > "$T/q/x.tmp"
run >/dev/null
[ -f "$T/q/x.tmp" ] && [ "$(cnt "$T/failed")" = 0 ] && ok ".tmp 그대로 남음" || bad ".tmp 처리"

echo "-- 6. 로그 파일명 제어문자 제거"
reset
printf '{"action":"add","email":"zz@gmail.com"}' > "$T/q/$(printf 'a\033[31mb').json" 2>/dev/null
OUT="$(run)"
echo "$OUT" | grep -q "$(printf '\033')" && bad "제어문자 로그에 남음" || ok "제어문자 없음"

echo "-- 7. 심볼릭 링크 케이스"
if [ "$HAS_LN" = 1 ]; then
    reset
    echo '{"action":"add","email":"sym@devhong.shop"}' > "$T/target.txt"
    ln -s "$T/target.txt" "$T/q/s.json"
    OUT="$(run)"
    [ "$(cat "$T/target.txt")" = '{"action":"add","email":"sym@devhong.shop"}' ] && ! echo "$OUT" | grep -q 'email add sym' && [ "$(cnt "$T/failed")" = 1 ] && ok "링크 json 은 failed 로, 대상 그대로" || bad "링크 json 처리"

    reset; rm -rf "$T/q"; mkdir "$T/real"; ln -s "$T/real" "$T/q"
    OUT="$(run)"; nRc=$?
    [ "$nRc" != 0 ] && echo "$OUT" | grep -q '심볼릭' && ok "QUEUE_DIR 링크면 거부" || bad "QUEUE_DIR 링크 거부 실패"
    rm -f "$T/q"

    reset; mkdir "$T/realf"; ln -s "$T/realf" "$T/failed"
    OUT="$(run)"; nRc=$?
    [ "$nRc" != 0 ] && echo "$OUT" | grep -q '심볼릭' && ok "FAILED_DIR 링크면 거부" || bad "FAILED_DIR 링크 거부 실패"
    rm -f "$T/failed"
else
    echo "  SKIP  이 환경은 ln -s 가 실제 심볼릭 링크를 만들지 못해 심볼릭 링크 케이스 3개를 건너뜀"
fi

echo "  결과: 실패 $nFail"
[ "$nFail" -eq 0 ]
