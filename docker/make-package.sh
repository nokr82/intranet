#!/bin/sh
# =====================================================================
# 배포 패키지 만들기 : dist/intranet-YYYYMMDD.zip
#   개발용 설정(config 의 db.php·secret.php·lock), 업로드 파일, 실행 데이터(data·mailqueue), vendor 는 제외
#   (vendor 는 Docker 빌드할 때 composer 가 설치)
# 사용 : sh docker/make-package.sh   (프로젝트 최상위 폴더에서)
# =====================================================================
set -e
cd "$(dirname "$0")/.."

NAME="intranet-$(date +%Y%m%d)"
mkdir -p dist
rm -f "dist/$NAME.zip"

zip -rq "dist/$NAME.zip" . \
    -x '.git/*' '.svn/*' '.vscode/*' '.idea/*' '.env' \
       'data/*' 'dist/*' 'vendor/*' '_tmp/*' '*.log' \
       'config/*' 'app/variables/db.php' \
       'files/*' 'public/upload/*' 'mailqueue' 'mailqueue/*'

# 빈 폴더 표시 파일은 다시 넣기 (압축을 풀었을 때 폴더가 있어야 함)
zip -q "dist/$NAME.zip" config/.gitkeep config/db.sample.php files/.gitkeep public/upload/.gitkeep

echo "만들었습니다 : dist/$NAME.zip"
