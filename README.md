# 인트라넷

게시판 · 메신저 · 캘린더 · 직원 디렉터리 사내 인트라넷. 꿀파일(ggulfile)과 같은 구조 (PHP 7.4+, 프레임워크 없음).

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
- 직원 디렉터리 추가 이전에 설치한 서버 : 회원 테이블에 칸(담당 업무·소개·프로필 사진)이 추가됨. **반드시 DB 를 먼저 고친 뒤 `git pull`** (먼저 pull 하면 회원 조회가 실패해 모두 로그아웃됨). 새 schema.sql 전체를 다시 실행하면 없는 칸만 추가됨 (여러 번 실행해도 안전)
  ```bash
  git fetch && git show origin/main:sql/schema.sql | docker compose exec -T db mariadb -uroot -p'DB_ROOT_비밀번호' intranet
  git pull
  ```
- 크롬 알림 : 직원마다 상단 종 버튼("알림 켜기")을 한 번 눌러 허용. 새 메시지와 업무 알림(담당자 지정·댓글·완료)이 PC 알림으로 뜸. 인트라넷 탭이 하나라도 열려 있어야 하고 HTTPS 주소에서만 동작 (DB 변경 없음)
- 프로필 사진은 `files/profile/` (Docker 는 `data/files/profile/`) 에 저장되고 로그인한 사람에게만 보임
- 보존 데이터는 전부 `data/` 아래 (DB, 설정, 첨부, 업로드)
- HTTPS 는 앞단에 nginx·Caddy 등 리버스 프록시를 두고 8080 으로 넘기는 방식 권장
- 배포 zip 만들기 : `sh docker/make-package.sh` → `dist/`

## 회사 메일 (선택)

직원이 인트라넷 메뉴 "메일" 만 누르면 회사 메일(`아이디@devhong.shop`)이 로그인된 상태로 열립니다.
메일서버(docker-mailserver)와 웹메일(Roundcube)을 같은 서버에 띄웁니다. **기본은 꺼져 있음** — `docker compose up -d` 는 지금처럼 app + db 만 실행합니다.

| 항목 | 값 (예시 서버) |
|---|---|
| 메일 도메인 / 메일 서버 | `devhong.shop` / `mail.devhong.shop` |
| 인트라넷 / 웹메일 | `https://intranet.devhong.shop` / `https://mail.devhong.shop` |
| 고정 IP | `54.116.246.201` |
| 외부에 여는 포트 | 25(메일 받기·보내기), 80·443(서버 nginx) 만. 465·587·993·8080·8081 은 열지 않음 |
| 메모리 상한 | mailserver 700MB, roundcube 256MB (+ 스왑 2GB) |
| 메일함 / 첨부 | 1인 5GB / 1통 25MB |

### 1. AWS 에 25번 포트 발송 제한 해제 신청 (먼저, 승인까지 며칠)

1. DNS 에 `A mail.devhong.shop → 54.116.246.201` 를 먼저 등록 (역방향 DNS 확인용)
2. AWS 콘솔 > Support > Create case > "Service limit increase" (또는 Lightsail 의 "Request to remove email sending limitations" 양식)
   - 역방향 DNS(PTR) : `54.116.246.201 → mail.devhong.shop` 도 같이 요청
   - 사용 사례 문구 예시 :
     > We run a small self-hosted mail server (docker-mailserver) for our company's own employees on this Lightsail instance (mail.devhong.shop). It sends only person-to-person business mail from our own domain devhong.shop to customers and partners — no marketing, newsletters or bulk mail. Expected volume is under 300 messages per day. SPF, DKIM and DMARC are configured, the server is not an open relay (authentication required, per-user rate limit 200/hour), and abuse@devhong.shop / postmaster@devhong.shop are monitored.
3. 승인 전에도 받기·내부 테스트는 가능. **거절되면** 아래 "AWS 거절 시 Brevo 중계" 로 전환

### 2. Lightsail 방화벽

인스턴스 > 네트워킹 > IPv4 방화벽 : **SSH(22), 25, 80, 443 만** 허용. (8080·8081·3307·465·587·993 은 추가하지 않음)

**IPv6 방화벽에는 25 를 열지 않음** (IPv6 를 켰다면 22·80·443 만). 메일서버는 IPv4 로만 25 를 받음(`0.0.0.0:25:25`) — IPv6 로 받으면 docker 를 거치며 보낸 쪽 IP 가 `172.30.0.1` 로 바뀌어 스팸 검사(Rspamd)·차단(Fail2ban)이 실제 IP 를 모르게 됨

### 3. DNS (도메인 구매처)

| 종류 | 이름 | 값 |
|---|---|---|
| A | `intranet.devhong.shop` | `54.116.246.201` |
| A | `mail.devhong.shop` | `54.116.246.201` |
| MX | `devhong.shop` | `mail.devhong.shop` (우선순위 10) |
| TXT | `devhong.shop` | `v=spf1 mx -all` |
| TXT | `_dmarc.devhong.shop` | `v=DMARC1; p=quarantine; rua=mailto:postmaster@devhong.shop` |
| TXT | `mail._domainkey.devhong.shop` | `mail-setup.sh` 가 화면에 출력하는 DKIM 값 |

### 4. 서버 nginx + HTTPS (certbot)

인트라넷은 `.env` 에서 `HTTP_BIND=127.0.0.1` (8080 을 서버 안에서만 열기) 로 바꾸고 `docker compose up -d`.

```nginx
# /etc/nginx/sites-available/intranet
server {
    listen 80;
    server_name intranet.devhong.shop;
    client_max_body_size 110m;                     # 첨부 20MB × 5개
    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
server {
    listen 80;
    server_name mail.devhong.shop;
    client_max_body_size 30m;                      # 메일 첨부 25MB + 여유
    location / {
        proxy_pass http://127.0.0.1:8081;          # roundcube 컨테이너
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/intranet /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d intranet.devhong.shop     # 인트라넷 인증서 (이미 받았으면 생략)
sudo certbot --nginx -d mail.devhong.shop      # 메일 인증서 : 반드시 따로 받기
sudo ls /etc/letsencrypt/live/                 # mail.devhong.shop 폴더가 있어야 메일서버가 시작됨
```

- 기존 intra nginx 설정이 이미 있으면 위 설정 중 `mail.devhong.shop` server 블록만 추가하고, 인증서도 `mail.devhong.shop` 것만 받음
- 메일서버·`mail-setup.sh` 는 `/etc/letsencrypt/live/mail.devhong.shop/` 인증서를 읽음 → `-d intranet... -d mail...` 처럼 한 번에 받으면 폴더 이름이 `intranet.devhong.shop` 이 되어 `mail-setup.sh` 가 중단되므로 **도메인별로 따로** 받을 것
- 인증서 갱신은 certbot 이 자동으로 함. 메일서버가 새 인증서를 못 읽은 것 같으면 `docker compose --profile mail restart mailserver`

### 5. 1회 설정 → 실행

```bash
git pull
sudo sh docker/mail-setup.sh            # 다시 실행해도 안전 (있는 것은 건너뜀)
docker compose --profile mail up -d --build
```

- 관리자 아이디 : `mail-setup.sh` 는 기본으로 `MAIL_ADMIN=hong` → `hong@devhong.shop` 계정을 만들고 `postmaster@`·`abuse@` 를 여기로 보냄. 다른 아이디로 하려면 `MAIL_ADMIN=아이디 sudo -E sh docker/mail-setup.sh` (이 아이디는 **인트라넷에 이미 있는 회원 아이디**여야 함 — 그래야 그 직원이 메뉴 "메일" 로 postmaster·abuse 메일을 받아 봄)
- **다른 도메인으로 설치** : 이 문서의 `devhong.shop`·`54.116.246.201` 을 실제 값으로 바꿔 읽고, 처음 한 번 `MAIL_DOMAIN=example.com MAIL_IP=1.2.3.4 MAIL_ADMIN=아이디 sudo -E sh docker/mail-setup.sh` 로 실행. 메일서버 이름은 기본 `mail.도메인` (다르면 `MAIL_HOST=` 도 함께). 이 값들이 `.env` 에 저장되고 compose·Roundcube·발송 한도·cron 스크립트가 모두 `.env` 에서 읽으므로 저장소 파일은 고칠 필요 없음. 나중에 도메인을 바꾸면 `.env` 의 `MAIL_DOMAIN`·`MAIL_HOST` 를 고친 뒤 `docker compose --profile mail up -d --force-recreate mailserver roundcube`
- 이 기능이 들어간 버전으로 처음 `git pull` 한 뒤 첫 `up` 에서는 설정이 바뀐 컨테이너가 잠깐 다시 만들어짐 (몇 초 끊김). 메일용 내부망 `172.30.0.0/24` 가 서버의 다른 망과 겹치지 않는지 먼저 확인 : `docker network ls` (+ `docker network inspect 망이름` 의 Subnet), `ip route`

(위 "다른 도메인으로 설치" 를 쓰면 아래 `hong@devhong.shop` 등은 그 값으로 바뀜)

`mail-setup.sh` 가 하는 일 :
- 자동 로그인 키 `data/config/mail.php` 생성 + 같은 값을 `.env` 의 `MAIL_SSO_KEY` 로
- `.env` 에 `MAIL_MASTER_USER=rcmaster`, `MAIL_MASTER_PASSWORD`, `ROUNDCUBE_DB_PASSWORD` (랜덤, 화면에 안 나옴) 등 추가
- MariaDB 에 `roundcube` DB·계정, `intranet_sso_nonce` 테이블
- 스왑 2GB (`/swapfile`, `/etc/fstab`) — 이미 스왑이 있으면 건너뜀
- mailserver 시작 → 계정이 하나도 없으면 관리자 계정 `hong@devhong.shop`(`MAIL_ADMIN`, 위 참고), Dovecot 마스터 계정, DKIM 키, `postmaster@`·`abuse@` → `hong@` 별칭
- 마지막에 **DNS 에 등록할 레코드(DKIM 포함)와 cron 줄**을 출력 → DKIM TXT 를 DNS 에 등록

이후 메일 기능을 쓰는 동안은 항상 `--profile mail` 을 붙입니다 (예 : `docker compose --profile mail up -d`, `docker compose --profile mail ps`).
profile 없이 `docker compose up -d` 를 해도 이미 떠 있는 메일 컨테이너는 그대로 둡니다.

### 6. cron (계정 요청 처리, 1분마다)

인트라넷은 메일 계정을 직접 만들지 못하고 `data/mail/queue/` 에 요청 파일만 씁니다. 서버의 root cron 이 처리합니다.

```bash
sudo crontab -e
* * * * * cd /home/ubuntu/intranet && sh docker/mail-queue.sh >> data/mail/mail-logs/queue.log 2>&1
```
(경로는 실제 설치 폴더로. `mail-setup.sh` 마지막 출력에 그대로 나옴)

### 7. 인트라넷 관리자 화면

1. 관리자 > 설정 : 메일 사용 **Y**, 메일 도메인 `devhong.shop`, 웹메일 주소 `https://mail.devhong.shop` → 저장
2. "메일 계정 일괄 생성" → 1분 안에 기존 직원 메일함 생성 (메일 주소로 못 쓰는 아이디는 목록으로 표시되고 건너뜀)
   - "큐 쓰기에 실패한 요청이 N건" 이 나오면 앱 이미지가 메일 기능 이전 것이라 큐 폴더가 root 소유인 경우 → `docker compose up -d --build app` 후 다시 시도 (확인 : `docker compose exec app ls -ld /var/www/intranet/mailqueue` 가 www-data)
3. 이후 직원 등록·사용 중지는 자동 반영 (사용 중지해도 메일함은 보존, 다시 사용하면 예전 메일 그대로)
4. 메뉴 "메일" → 새 탭에서 웹메일이 열리는지 확인

### 발송 방식 (`MAIL_SMTP_MODE`)

Roundcube 가 메일서버로 보낼 때의 인증 방식. 서버 시험 결과(마스터 계정으로 SMTP 인증 시 보내는 사람 검사가 제대로 되는지)에 따라 정합니다.

| 값 | 동작 |
|---|---|
| `master` (기본) | `직원주소*rcmaster` + 마스터 비밀번호로 SMTP 인증 → 메일서버가 로그인한 주소로만 발송 허용 |
| `internal` | Roundcube 컨테이너(172.30.0.10) 하나만 무인증 발송 허용, 보내는 사람 검사는 Roundcube 플러그인이 함 |

발송 한도(Rspamd, `docker/mailserver/rspamd/override.d/ratelimit.conf`) : `master` 는 로그인 사용자당 1시간 200통(`user`).
`internal` 은 SMTP 로그인이 없어 `user` 한도가 적용되지 않으므로, 봉투 발신자가 `@devhong.shop` 인 메일을 **발신 주소당 1시간 200통**(`own_domain_sender`)으로 따로 제한합니다
(플러그인이 봉투 발신자 = 로그인 주소로 강제하므로 사실상 직원 1명당 200통). 이 파일은 틀이고, 도메인 자리(`__MAIL_DOMAIN__`)는 컨테이너가 시작될 때 `user-patches.sh` 가 `.env` 의 `MAIL_DOMAIN` 으로 채움.

바꾸는 법 : `.env` 의 `MAIL_SMTP_MODE` 수정 후 두 컨테이너를 다시 만들기 (설정 파일이 처음 상태에서 다시 적용되도록)

```bash
docker compose --profile mail up -d --force-recreate mailserver roundcube
docker compose logs mailserver | grep user-patches      # "발송 방식 internal/master" 확인
```

### AWS 거절 시 Brevo 중계

받기는 그대로 우리 서버 25번, **보내기만** Brevo(무료 하루 약 300통)의 587 포트를 거칩니다. 인트라넷·Roundcube 는 바뀌는 것 없음.

1. Brevo 가입 → Senders, Domains > 도메인 `devhong.shop` 추가 → Brevo 가 알려주는 **도메인 인증 레코드**(인증 코드 TXT, DKIM TXT 또는 CNAME)를 DNS 에 등록하고 인증 완료
2. Brevo > SMTP & API > SMTP 탭에서 로그인과 SMTP 키 확인
3. DNS SPF 변경 : `devhong.shop TXT "v=spf1 mx include:spf.brevo.com -all"`
4. `.env` 에 추가 (비밀값은 `.env` 에만) :
   ```
   DEFAULT_RELAY_HOST=[smtp-relay.brevo.com]:587
   RELAY_USER=Brevo SMTP 로그인
   RELAY_PASSWORD=Brevo SMTP 키
   ```
5. `docker compose --profile mail up -d --force-recreate mailserver`
6. 역방향 DNS(PTR) 는 Brevo 쪽 IP 기준이라 우리 쪽은 필요 없음. 하루 한도를 넘으면 다음 날까지 발송 대기

### 운영 메모

| 할 일 | 명령 |
|---|---|
| 상태 / 메모리 | `docker compose --profile mail ps` / `docker stats --no-stream` / `free -m` |
| 메일서버 로그 | `docker compose logs -f mailserver`, 계정 큐 로그 `data/mail/mail-logs/queue.log` |
| 처리 못한 계정 요청 | `data/mail/queue-failed/` (형식 오류 등, 원인 확인 후 삭제) |
| 계정 목록 / 별칭 | `docker exec mailserver setup email list` / `docker exec mailserver setup alias list` |
| 백업 | 기존과 같음 : `docker compose --profile mail stop` 후 `data/` 폴더 복사 (`data/mail` 포함) |
| 메일 끄기 | `docker compose --profile mail stop mailserver roundcube` + 관리자 설정 메일 사용 N |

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
files/                              첨부파일·프로필 사진 저장 (웹 루트 밖)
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
