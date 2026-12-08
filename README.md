# 인트라넷

게시판 · 메신저 · 캘린더 사내 인트라넷. 꿀파일(ggulfile)과 같은 구조 (PHP 7.4+, 프레임워크 없음).

## Docker 로 설치 (권장)

서버에 Docker 만 있으면 됩니다. PHP·DB·웹서버가 함께 들어 있습니다.

```bash
unzip intranet-YYYYMMDD.zip -d intranet && cd intranet
cp .env.example .env          # DB 비밀번호 2개를 반드시 바꾸기
docker compose up -d --build
docker compose logs app       # "설치 토큰" 확인
```

브라우저로 `http://서버주소:8080` 접속 → 설치 토큰 입력 → DB 연결(자동 입력됨) → 회사·관리자 입력 → 끝.

| 할 일 | 명령 |
|---|---|
| 중지 / 시작 | `docker compose stop` / `docker compose start` |
| 업데이트 (코드) | `git pull` 만 하면 바로 반영 (app·db·tpl·sql·public 폴더를 컨테이너에 연결) |
| 업데이트 (재빌드 필요) | `docker/`, `composer.json` 이 바뀌었거나 클래스 파일을 삭제·이름 변경했을 때 `docker compose up -d --build` |
| 백업 | `docker compose stop` 후 `data/` 폴더 복사 |
| 로그 | `docker compose logs -f app` |

- 업무 기능 추가 이전에 설치한 서버 : sql/schema.sql 의 "업무" 구획(TBL_PROJECT ~ TBL_TASK_FILE) CREATE 문만 DB 에서 한 번 실행 (순서 주의 : 테이블을 먼저 만든 뒤 `git pull` 할 것 — 먼저 pull 하면 헤더 배지가 /task/myCount 를 호출하며 DB 오류 로그가 쌓임)
- 자원 예약 추가 이전에 설치한 서버 : sql/schema.sql 의 "자원 예약" 구획(TBL_RESOURCE, TBL_RESOURCE_BOOKING) CREATE 문 2개를 DB 에서 한 번 실행 (테이블을 먼저 만든 뒤 `git pull` 할 것)
- 게시판 투표 추가 이전에 설치한 서버 : sql/schema.sql 의 TBL_BOARD_POLL, TBL_BOARD_POLL_ITEM, TBL_BOARD_POLL_VOTE CREATE 문 3개를 DB 에서 한 번 실행 (실행 전에는 투표 칸만 숨겨지고 게시판은 그대로 동작)
- 보존 데이터는 전부 `data/` 아래 (DB, 설정, 첨부, 업로드)
- HTTPS 는 앞단에 nginx·Caddy 등 리버스 프록시를 두고 8080 으로 넘기는 방식 권장
- 배포 zip 만들기 : `sh docker/make-package.sh` → `dist/`

## 구조

```
app/{폴더}/{Folder}Controller.php   URL /{폴더}/{메서드} 로 호출
app/{폴더}/*Model.php               App\Model 상속 → $this->connection()->getRow() 등
app/variables/site.php              공통 설정 (로그인 유지, 첨부 제한 등)
db/MySQLiClass.php                  쿼리 함수 (DB 1개, connection())
config/                             설치별 설정 db.php · secret.php · installed.lock (git 제외, 설치 마법사가 생성)
docker/                             Dockerfile · nginx · php.ini · 시작 스크립트 · 패키지 스크립트
tpl/pc/...                          화면 (inc/header, inc/bottom 공통)
public/                             웹 루트 (index.php, css, js, plugins, upload)
files/                              첨부파일 저장 (웹 루트 밖)
sql/schema.sql                      전체 테이블 + 초기 데이터 (이 파일 하나)
```

## 직접 설치 (Docker 없이)

1. 빈 DB 와 계정 만들기 (테이블은 설치 마법사가 `sql/schema.sql` 로 생성)
2. `composer install` (HTMLPurifier. PHP 없는 곳에서는 `docker run --rm -v $(pwd):/app composer:2 install`)
3. 웹 서버 문서 루트를 `public/` 으로, 없는 파일은 `index.php` 로 전달 (아래 nginx 예시)
4. `config/`, `files/`, `public/upload/` 에 PHP 쓰기 권한
   php.ini : `upload_max_filesize = 20M`, `post_max_size = 110M` (첨부 20MB × 5개 기준)
5. 브라우저로 접속 → 설치 마법사 (설치 토큰 = 서버의 `config/install.token` 내용)
6. 설치 마법사에서 정한 관리자 계정으로 로그인

```nginx
# /etc/nginx/sites-available/intranet  (VM nginx → php74-fpm 컨테이너)
# VM 경로 /mnt/hgfs/dev_test  =  컨테이너 경로 /var/www/dev_test
server {
    listen 80;
    server_name dev.intranet.local;
    root /mnt/hgfs/dev_test/intranet/public;      # 정적 파일 (VM 경로)
    index index.php;

    client_max_body_size 20m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # 업로드 폴더에서 PHP 실행 금지
    location ^~ /upload/ {
        location ~ \.php$ { return 403; }
    }

    location ~ \.php$ {
        fastcgi_pass 127.0.0.1:9000;                # php74-fpm
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/dev_test/intranet/public$fastcgi_script_name;   # 컨테이너 경로
        fastcgi_param DOCUMENT_ROOT   /var/www/dev_test/intranet/public;
    }
}
```
