# 인트라넷

게시판 · 메신저 · 캘린더 사내 인트라넷. 꿀파일(ggulfile)과 같은 구조 (PHP 7.4+, 프레임워크 없음).

## 구조

```
app/{폴더}/{Folder}Controller.php   URL /{폴더}/{메서드} 로 호출
app/{폴더}/*Model.php               App\Model 상속 → connection('master'|'slave')
app/variables/site.php              설치별 고정 설정 (암호화 키 등)
db/MySQLiClass.php                  DB 접속 정보 + 쿼리 함수
tpl/pc/...                          화면 (inc/header, inc/bottom 공통)
public/                             웹 루트 (index.php, css, js, plugins, upload)
files/                              첨부파일 저장 (웹 루트 밖)
sql/schema.sql                      테이블 생성 + 초기 관리자
```

## 설치

1. `mysql -u root -p < sql/schema.sql`
2. `db/MySQLiClass.php` 의 `getDbInfo()` 에 DB 접속 정보 입력
3. `app/variables/site.php` 의 `cSecretKey` 새로 생성해서 교체
   `php -r "echo bin2hex(random_bytes(32));"`
4. `composer dump-autoload`
5. 웹 서버 문서 루트를 `public/` 으로, 없는 파일은 `index.php` 로 전달 (아래 nginx 예시)
6. `public/upload/` 에 PHP 쓰기 권한
7. 로그인 : `admin` / `admin1234!` → 관리자 > 회사 설정에서 회사명·로고 변경

```nginx
server {
    listen 80;
    server_name dev.intranet.local;
    root /mnt/hgfs/dev_test/intranet/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass 127.0.0.1:9000;              # php74-fpm
        include fastcgi_params;
        # PHP-FPM 컨테이너 안에서 보이는 경로로 맞출 것
        fastcgi_param SCRIPT_FILENAME /컨테이너경로/intranet/public$fastcgi_script_name;
    }

    # 업로드 폴더에서 PHP 실행 금지
    location ^~ /upload/ {
        location ~ \.php$ { return 403; }
    }
}
```
