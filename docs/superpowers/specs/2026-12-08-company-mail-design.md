# 사내 메일 통합 설계 (자체 메일서버 + Roundcube + 인트라넷 자동 로그인)

작성일 : 2026-12-08

## 1. 왜 만드는가

- 직원이 인트라넷에 로그인한 상태에서 **별도 로그인 없이** 회사 메일(`아이디@devhong.shop`)을 읽고 쓴다.
- 거래처·고객 등 **회사 밖과 메일을 주고받는다** (사내 전용 아님).
- 유료 메일 서비스(하이웍스·Google Workspace 등) 비용을 쓰지 않는다 → 메일서버를 기존 Lightsail 서버에 직접 운영.

## 2. 목표 / 비목표 / 실패 조건

**목표**
- 외부 메일 송수신이 되고, 보낸 메일이 Gmail·네이버·다음에서 스팸함이 아닌 받은편지함으로 들어간다.
- 인트라넷 메뉴 "메일" 클릭 → 웹메일(Roundcube)이 이미 로그인된 상태로 열린다.
- 관리자가 인트라넷에서 직원을 등록하면 메일함이 자동으로 생기고, 사용 중지하면 메일 로그인이 막힌다.
- 메일 데이터도 기존 백업 방식(`./data` 폴더 복사)에 포함된다.

**비목표 (이번 범위 아님)**
- 인트라넷 디자인으로 메일 화면을 직접 개발 (B안 — 채택 안 함)
- 휴대폰 메일 앱·Outlook 연결 (IMAP 포트는 열어두지만 직원별 비밀번호 안내·화면은 이번에 만들지 않음)
- 인트라넷 메인 화면의 "안 읽은 메일 수" 위젯·메일 알림 (1차 완료 후 별도 작업)
- 공용 메일 주소(info@, sales@ 등) 관리 화면 — 필요하면 서버에서 수동 설정
- 바이러스 검사(ClamAV) — 메모리 부족으로 끔

**실패 조건 (돌아가도 실패로 보는 것)**
- 보낸 메일이 상대방 스팸함으로 가는 상태가 계속됨
- 인트라넷 로그인만으로 **다른 직원의** 메일함에 들어갈 수 있는 구멍
- 메일서버 때문에 인트라넷이 메모리 부족으로 느려지거나 죽음
- 오픈 릴레이(외부인이 우리 서버로 스팸 발송)

## 3. 환경·제약

| 항목 | 값 |
|---|---|
| 서버 | AWS Lightsail, Ubuntu, 2GB RAM / 2 vCPU / 60GB SSD, 서울 |
| 고정 IP | 54.116.246.201 (IPv6 도 있음 → IPv6 PTR 을 못 맞추면 메일 발송은 IPv4 만 사용) |
| 도메인 | devhong.shop (구매 완료, DNS 레코드는 아직 없음) |
| 인트라넷 | Docker compose (app: nginx+PHP 8.3, db: MariaDB 11.4), 데이터는 `./data` |
| 인증 방식 | 세션 없음. 로그인 쿠키 `nUserNo` = AES 암호화("회원번호\|만료시각"), 키는 `config/secret.php` |
| 아이디 규칙 | `^[a-z0-9_.]{3,30}$` (admin 직원 등록 화면) |
| 배포 | 이 인트라넷은 설치 마법사·배포 zip 이 있는 설치형 → 메일 기능이 다른 설치본을 깨뜨리면 안 됨 |
| 비용 | 추가 비용 0원 (오픈소스만 사용) |

## 4. 검토한 방식 (Approaches)

| 방식 | 내용 | 장단점 | 결정 |
|---|---|---|---|
| **A. docker-mailserver + Roundcube + 자동 로그인** | 메일서버·웹메일은 검증된 오픈소스, 인트라넷은 계정 연동과 자동 로그인만 개발 | 빠르고 기능 완성도 높음 / 웹메일 화면 디자인이 인트라넷과 다름 | **채택** |
| B. 메일서버 + 인트라넷 자체 메일 화면 개발 | PHP 로 IMAP/SMTP 직접 연결 | 디자인 통일 / 개발량 큼, MIME·인코딩·HTML 보안을 직접 책임 | 탈락 |
| C. Mailcow 올인원 | 관리화면 포함 패키지 | 메모리 6GB+ 필요 → 2GB 서버에 불가 | 탈락 |
| (참고) 유료 메일 서비스 | 하이웍스·Google Workspace | 비용 발생 → 사용자가 무료 원함 | 탈락 |

사용자 선택 : **A안**.

## 5. 전체 구조

```
인터넷
  │ 25(받기)        443/80(웹)                 465·587(보내기), 993(IMAP)
  ▼                 ▼
┌───────────── Lightsail (54.116.246.201) ─────────────────────────┐
│ 서버 nginx (HTTPS, Let's Encrypt)                                 │
│   intranet.devhong.shop → 127.0.0.1:8080 (인트라넷 app)              │
│   mail.devhong.shop  → 127.0.0.1:8081 (roundcube)                 │
│                                                                    │
│ docker compose                                                     │
│   app        : 인트라넷 (기존)                                     │
│   db         : MariaDB (기존 + roundcube 용 DB 추가)               │
│   mailserver : docker-mailserver (Postfix·Dovecot·Rspamd·Fail2ban) │
│   roundcube  : roundcube/roundcubemail (+ 자동 로그인 플러그인)    │
└────────────────────────────────────────────────────────────────────┘
```

## 6. 결정된 사항 (How)

### 6-1. 메일서버 (docker-mailserver)
- 이미지 : `ghcr.io/docker-mailserver/docker-mailserver` (버전 고정)
- 호스트명 : `mail.devhong.shop`, 메일 도메인 : `devhong.shop`
- 켬 : Postfix, Dovecot(IMAP), Rspamd(스팸 판정 + DKIM 서명), Fail2ban
- 끔 : ClamAV, POP3, SpamAssassin/Amavis(Rspamd 로 대체)
- TLS 인증서 : 서버 nginx 가 받은 Let's Encrypt 인증서(`mail.devhong.shop`)를 읽기 전용으로 연결
- 메일함 용량 : 1인당 기본 5GB (60GB 디스크 기준), 첨부 1통 최대 25MB
- 데이터 : `./data/mail/{mail-data,mail-state,mail-logs,config}` → 기존 백업에 포함

### 6-2. 계정 연동 (인트라넷 → 메일서버)
- 메일 주소 = `cUserId@devhong.shop`. 아이디 규칙상 점(.)으로 시작·끝나거나 `..` 이 있으면 메일 주소로 못 쓰므로 **직원 등록 검증에 이 조건 추가**.
- 메일함 비밀번호는 인트라넷 비밀번호와 **무관한 랜덤 값**(직원은 모름). 웹메일은 아래 대리 로그인으로만 들어감.
- **인트라넷은 메일서버 설정 폴더에 쓰기 권한을 갖지 않는다** (검토 반영 — 그 폴더에 마스터 계정 파일·DKIM 개인키가 있음). 대신 "요청 큐" 방식 :
  - 인트라넷은 `./data/mail/queue/` (이 폴더만 쓰기 가능) 에 요청 파일을 만든다 : `{"action":"add|del","email":"아이디@devhong.shop"}` (비밀번호 미포함)
  - 서버(호스트)의 cron 스크립트 `docker/mail-queue.sh` 가 1분마다 큐를 읽어 형식을 검증(`@devhong.shop` 주소, add/del 만 허용)한 뒤 `docker exec mailserver setup email add|del` 실행, 처리한 파일 삭제. add 시 랜덤 비밀번호는 이 스크립트가 만든다.
  - 따라서 계정 생성·중지는 **최대 1분 지연** (관리자 화면에 안내 문구)
  - 사용 중지(emUse=N) : 계정 삭제(del) → 다음 요청부터 로그인 불가. **메일 데이터는 지우지 않음** (메일함 보존 옵션 사용). 다시 사용 Y → add 로 새 랜덤 비밀번호, 예전 메일 그대로
- 기존 직원 : 관리자 화면에 "메일 계정 일괄 생성" 버튼 1개 (이미 있는 계정은 건너뜀). **메일 주소로 못 쓰는 아이디는 건너뛰고 목록으로 보여줌** (아이디 수정 기능이 없으므로 이름 변경 기능은 만들지 않음) — 빌더 판단
- `TBL_MEMBER.cEmail` 은 개인 연락용 메일로 그대로 두고, 회사 메일 주소는 `cUserId` 로 계산 (DB 컬럼 추가 없음)

### 6-3. 자동 로그인 (인트라넷 → Roundcube)
- docker-mailserver 의 **Dovecot 마스터 계정** 1개 생성 (`setup dovecot-master add <이름>`). 마스터 계정으로 `직원주소*마스터` 형식 로그인 시 그 직원 메일함에 접속 가능.
- 마스터 비밀번호는 Roundcube 컨테이너 환경변수(`.env`)에만 둔다. 인트라넷·브라우저에는 절대 안 감.
- **마스터 로그인은 Roundcube 컨테이너 내부 네트워크에서만 허용** (Dovecot master passdb `allow_nets` 를 docker 내부 대역으로 제한). Roundcube 는 docker 내부망으로 메일서버에 접속.
- **1차에서는 993·465·587 포트를 외부에 열지 않는다** (직원별 비밀번호가 없으므로 외부에서 쓸 일이 없고, 열면 마스터 계정이 무차별 대입 대상이 됨). 휴대폰·Outlook 연결을 만들 때 연다.
- Fail2ban 은 외부 25번 포트만 대상. Roundcube 컨테이너 IP 는 예외 (모든 웹메일 로그인이 이 IP 에서 오므로 차단되면 전원 먹통)
- SSO 공유키 : 기존 `config/secret.php`(로그인 쿠키 키, 설치 마법사가 만듦)는 **건드리지 않는다**. 새 파일 `config/mail.php` (`cMailSsoKey`, 64자 hex) 를 메일 설정 시 생성하고, 같은 값을 `.env` 의 `MAIL_SSO_KEY` 로 Roundcube 에 전달. 토큰 암호화는 `opensslEncrypt2` 를 키 인자를 받는 형태로 일반화하거나 별도 함수로 구현 (빌더 판단)
- 흐름 :
  1. 직원이 인트라넷 메뉴 "메일" 클릭 → `/mail/go` (로그인 필수)
  2. 인트라넷이 1회용 토큰 생성 : `opensslEncrypt2("회원번호|메일주소|만료시각(60초)|랜덤")` — 별도 공유키 `cMailSsoKey`(64자 hex, `config/secret.php` 에 추가) 사용
  3. `https://mail.devhong.shop/?_task=login&_action=sso&t=토큰` 으로 이동
  4. Roundcube 플러그인 `intranet_sso` 가 같은 공유키로 복호화·만료 확인 → 토큰 재사용 막기 위해 랜덤값을 Roundcube DB 에 60초 기록 → `메일주소*마스터` + 마스터 비밀번호로 IMAP 로그인
  5. 성공 → 받은편지함. 실패 → "인트라넷에서 다시 열어주세요" 안내
- 메일 발송(SMTP)도 마스터 계정으로 인증하되, **보내는 사람 주소는 로그인한 직원 주소로 고정** → 다른 직원 이름으로 발송 불가
  - docker-mailserver `SPOOF_PROTECTION=1` 켜기 (기본값은 꺼짐)
  - **⚠ 구현 첫 단계에서 검증(스파이크)** : `직원*마스터` 로 SASL 인증했을 때 Postfix 가 로그인 이름을 "직원 주소"로 보는지 확인. 마스터 이름으로 보면 발송이 전부 거부되거나 위장 방지가 무의미해짐 → 이 경우 Roundcube 가 SMTP 는 내부망에서 인증 없이(`mynetworks` 에 Roundcube 컨테이너만) 보내고, 보내는 사람 검증은 Roundcube 플러그인에서 강제하는 방식으로 전환
  - Postfix 검증은 봉투 주소만 보므로 메일 헤더 From 은 **Roundcube 신원(identity) 편집 금지**로 막음 (`identities_level` 잠금)
  - 1차에서는 공용 주소(info@ 등)로 보내기 없음 — 본인 주소로만 발송
- Roundcube 는 기본적으로 로그인 이름(`a@devhong.shop*마스터`)으로 사용자·신원을 만들기 때문에 `intranet_sso` 플러그인이 **실제 주소로 사용자 이름을 바꾸고 신원(이름 = 인트라넷 이름, 주소 = 회사 주소)을 직접 생성**해야 함
- Roundcube 자체 로그인 화면(아이디/비번 입력)은 막는다 → 반드시 인트라넷 경유
- 인트라넷 로그아웃 시 Roundcube 세션은 남을 수 있음 → Roundcube 세션 수명 2시간으로 제한 (사용 중지된 직원은 계정 삭제로 다음 요청부터 바로 차단되므로 세션 수명은 보안 장치가 아님)
- 열리는 방식 : 메뉴 클릭 시 **새 탭**으로 열림 (iframe 미사용 — 쿠키·보안 헤더 문제 회피)

### 6-4. Roundcube
- 이미지 : `roundcube/roundcubemail` (apache, 버전 고정), DB 는 기존 MariaDB 에 `roundcube` DB·계정 추가
- 한국어 기본, 스킨 elastic, 첨부 최대 25MB
- 플러그인 : `intranet_sso`(직접 개발), `archive`, `zipdownload`, `markasjunk`
- 별도 서브도메인(`mail.devhong.shop`) → 받은 메일의 악성 스크립트가 인트라넷 쿠키에 닿지 못하게 분리

### 6-5. 인트라넷 쪽 변경
- `app/mail/MailController.php` : `/mail/go` (토큰 발급·이동)
- `app/mail/MailAccount.php` : 계정 파일 추가/제거, 일괄 생성
- `app/admin/AdminController.php` : 직원 등록·사용여부 변경 시 메일 계정 반영, 아이디 검증 강화
- 관리자 설정 : 메일 사용 여부, 메일 도메인, 웹메일 주소 (`TBL_SETTING`)
- `tpl/pc/inc/header.php` : 메뉴에 "메일" (메일 사용 Y 일 때만)
- 메일 기능 OFF(기본값)면 위 코드가 전부 비활성 → 다른 설치본 영향 없음

### 6-6. 설치·배포 (설치형 제품 보호)
- `docker-compose.yml` 에 mailserver·roundcube 를 **`profiles: ["mail"]`** 로 추가 → `docker compose --profile mail up -d` 일 때만 실행. 기본 설치본은 지금과 동일.
- `README.md` 에 메일 설치 절차 추가 (아래 7장)

### 6-7. 메모리 (2GB)
- 서버에 스왑 2GB 추가
- 컨테이너 메모리 상한 : mailserver 700MB, roundcube 256MB (나머지 인트라넷·DB)
- 운영 중 메모리 부족 시 4GB 요금제로 상향 (설계 변경 없음)

## 7. 서버·외부 설정 (사람이 해야 하는 일)

1. **AWS** : Lightsail 25번 포트 발송 제한 해제 + 역방향 DNS(54.116.246.201 → mail.devhong.shop) 신청
   - 신청은 **지금 바로** 넣고, 승인 기다리는 동안 코드 작업은 병행 (승인 전에는 받기·내부 테스트만 가능)
   - 신청 전에 DNS `A mail.devhong.shop → 54.116.246.201` 먼저 등록 (역방향 DNS 확인용)
   - **거절 시 대안 (사용자 결정) : 무료 발송 중계 서비스(Brevo 무료 요금제, 하루 약 300통)**
     - 받기는 그대로 우리 서버 25번 포트 (들어오는 25번은 AWS 가 막지 않음)
     - 보내기만 Postfix `relayhost` 로 중계 서비스의 587 포트 경유 (docker-mailserver `DEFAULT_RELAY_HOST` + `RELAY_USER`/`RELAY_PASSWORD`, 바깥으로 나가는 587 은 막혀 있지 않음)
     - SPF 에 중계 서비스 추가 (`v=spf1 mx include:spf.brevo.com -all`), 중계 서비스 쪽 도메인 인증(DKIM 레코드) 추가 등록
     - 역방향 DNS 는 중계 서비스 IP 기준이므로 우리 쪽 PTR 불필요
     - 하루 발송 한도 초과 시 다음 날까지 발송 대기 → 운영 중 한도가 모자라면 유료 전환 또는 AWS 재신청
     - 설계상 이 전환은 docker-mailserver 환경변수와 DNS 만 바뀌고 인트라넷·Roundcube 코드는 그대로
2. **Lightsail 방화벽** : 25, 80, 443 만 열기 (465·587·993 은 1차에서 닫음, 8080·8081 은 열지 않음)
3. **DNS (도메인 구매처)**
   - `A  intranet.devhong.shop → 54.116.246.201`
   - `A  mail.devhong.shop  → 54.116.246.201`
   - `MX devhong.shop → mail.devhong.shop (우선순위 10)`
   - `TXT devhong.shop  "v=spf1 mx -all"`
   - `TXT mail._domainkey.devhong.shop  (docker-mailserver 가 만든 DKIM 공개키)`
   - `TXT _dmarc.devhong.shop  "v=DMARC1; p=quarantine; rua=mailto:postmaster@devhong.shop"`
4. **서버 nginx + Let's Encrypt** : intra / mail 두 도메인 HTTPS, 인트라넷은 `HTTP_BIND=127.0.0.1`
5. 스왑 2GB 추가
6. `postmaster@devhong.shop`, `abuse@devhong.shop` → 관리자(hong) 메일함으로 별칭 (빌더 판단, 바꾸려면 `setup alias`)
7. cron 등록 : `* * * * * /경로/intranet/docker/mail-queue.sh`

## 8. 확인 방법 (완료 기준)

- mail-tester.com 점수 9/10 이상
- Gmail·네이버로 보내고 받기 → 받은편지함 도착, 한글 제목·첨부 정상
- 직원 A 로 인트라넷 로그인 → 메일 클릭 → A 메일함. 토큰을 다시 쓰거나 60초 지나면 거부
- 직원 B 의 주소로 보내는 사람 위장 발송 시도 → 거부
- 사용 중지 직원 → 메일 로그인 불가, 다시 사용 시 예전 메일 그대로
- 외부에서 인증 없이 다른 도메인으로 릴레이 시도 → 거부
- `docker compose up -d` (profile 없이) → 기존 인트라넷 그대로 동작

## 9. 빌더에게 맡기는 것

- docker-mailserver·Roundcube 세부 환경변수, 버전 번호
- `intranet_sso` 플러그인 내부 구현 (Roundcube 플러그인 API 사용 방식)
- 계정 파일 갱신 시 동시성 처리 세부
- 관리자 화면 문구·버튼 배치
