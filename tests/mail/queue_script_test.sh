#!/bin/sh
# docker/mail-queue.sh 테스트 : 임시 폴더 + DMS="echo DMS" (실제 docker 사용 안 함)
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
T="$(mktemp -d)"
trap 'rm -rf "$T"' EXIT
mkdir -p "$T/q"
nFail=0
ok()  { echo "  PASS  $1"; }
bad() { echo "  FAIL  $1"; nFail=$((nFail+1)); }

printf '%s\n' 'hong@devhong.shop|{SHA512-CRYPT}x' 'kim@devhong.shop|{SHA512-CRYPT}y' > "$T/accounts.cf"
echo '{"action":"del","email":"hong@devhong.shop"}' > "$T/q/001.json"
echo '{"action":"add","email":"lee@devhong.shop"}' > "$T/q/002.json"
echo '{"action":"add","email":"../x@devhong.shop"}' > "$T/q/003.json"
echo '{"action":"add","email":"evil@gmail.com"}' > "$T/q/004.json"
echo '{"action":"rm","email":"kim@devhong.shop"}' > "$T/q/005.json"

OUT="$(QUEUE_DIR="$T/q" ACCOUNTS_FILE="$T/accounts.cf" MAIL_DOMAIN=devhong.shop DMS="echo DMS" sh "$ROOT/docker/mail-queue.sh" 2>&1)"
echo "$OUT"

[ "$(cat "$T/accounts.cf")" = 'kim@devhong.shop|{SHA512-CRYPT}y' ] && ok "계정 파일에 kim 줄만 남음" || bad "계정 파일 내용: $(cat "$T/accounts.cf")"
echo "$OUT" | grep -q 'DMS email add lee@devhong.shop ' && ok "email add 호출" || bad "email add 호출 없음"
echo "$OUT" | grep -q 'DMS quota set lee@devhong.shop 5G' && ok "quota set 호출" || bad "quota set 호출 없음"
echo "$OUT" | grep -q 'email del' && bad "email del 사용 금지" || ok "email del 미사용"
[ "$(ls "$T/q/failed" 2>/dev/null | wc -l | tr -d ' ')" = 3 ] && ok "failed/ 3개" || bad "failed 개수"
[ "$(ls "$T/q"/*.json 2>/dev/null | wc -l | tr -d ' ')" = 0 ] && ok "큐 비어 있음" || bad "큐에 json 남음"

echo "  결과: 실패 $nFail"
[ "$nFail" -eq 0 ]
