#!/bin/sh
# tests/ 아래의 *_test.php (php 실행) 와 *_test.sh (sh 실행) 를 모두 돌린다.
cd "$(dirname "$0")/.." || exit 1
nFail=0
for cFile in $(find tests -name '*_test.php' -o -name '*_test.sh' | sort); do
    echo "== $cFile"
    case "$cFile" in
        *.php) php "$cFile" ;;
        *.sh)  sh "$cFile" ;;
    esac
    if [ $? -eq 0 ]; then echo "-> PASS $cFile"; else echo "-> FAIL $cFile"; nFail=$((nFail+1)); fi
done
echo "실패한 파일 수: $nFail"
[ "$nFail" -eq 0 ]
