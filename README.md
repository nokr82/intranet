# 인트라넷

게시판 · 메신저 · 캘린더 사내 인트라넷. 꿀파일(ggulfile)과 같은 구조 (PHP 7.4+, 프레임워크 없음).

## 구조

```
app/{폴더}/{Folder}Controller.php   URL /{폴더}/{메서드} 로 호출
app/{폴더}/*Model.php               App\Model 상속 → connection('master'|'slave')
app/variables/site.php              설치별 고정 설정 (암호화 키 등)
db/MySQLiClass.php                  쿼리 함수 (DB 1개, connection())
app/variables/db.php                DB 접속 정보 (git 제외, db.sample.php 참고)
tpl/pc/...                          화면 (inc/header, inc/bottom 공통)
public/                             웹 루트 (index.php, css, js, plugins, upload)
files/                              첨부파일 저장 (웹 루트 밖)
sql/schema.sql                      전체 테이블 + 초기 데이터 (이 파일 하나)
```

## 설치

1. DB 를 만들고 테이블 생성 (SQL 은 `sql/schema.sql` 하나)
   `mariadb -u root -p intranet < sql/schema.sql`
2. `app/variables/db.sample.php` 를 `db.php` 로 복사해서 DB 접속 정보 입력 (git 제외 파일)
3. `app/variables/site.php` 의 `cSecretKey` 새로 생성해서 교체
   `php -r "echo bin2hex(random_bytes(32));"`
4. `composer install` (HTMLPurifier 포함. PHP 없는 곳에서는 `docker run --rm -v $(pwd):/app composer:2 install`)
5. 웹 서버 문서 루트를 `public/` 으로, 없는 파일은 `index.php` 로 전달 (아래 nginx 예시)
6. `public/upload/`, `files/` 에 PHP 쓰기 권한
   php.ini : `upload_max_filesize = 20M`, `post_max_size = 110M` (첨부 20MB × 5개 기준)
7. 로그인 : `admin` / `admin1234!` → 비밀번호 변경 → 관리자 > 회사 설정에서 회사명·로고 변경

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
