# 사내 메일 통합 구현 계획

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Lightsail 서버에 docker-mailserver + Roundcube 를 붙이고, 인트라넷 로그인만으로 웹메일이 자동 로그인되게 하며, 직원 등록·사용 중지가 메일 계정에 자동 반영되게 한다.

**Architecture:** 메일 송수신은 docker-mailserver, 화면은 Roundcube. 인트라넷은 (1) 1회용 암호화 토큰을 만들어 Roundcube 로 보내고 (2) 계정 추가/삭제 "요청 파일"만 큐 폴더에 쓴다. Roundcube 플러그인 `intranet_sso` 가 토큰을 검증해 Dovecot 마스터 계정으로 대리 로그인하고, 호스트 cron 스크립트가 큐를 읽어 메일 계정을 바꾼다. 모든 메일 컨테이너는 compose profile `mail` 로 선택 실행.

**Tech Stack:** PHP 7.4/8.x (인트라넷, 프레임워크 없음), MariaDB 11.4, docker-mailserver (Postfix·Dovecot·Rspamd·Fail2ban), Roundcube (`roundcube/roundcubemail` apache 이미지), bash, Docker compose.

**Spec:** [docs/superpowers/specs/2026-12-08-company-mail-design.md](../specs/2026-12-08-company-mail-design.md)

## Global Constraints

- 인트라넷 PHP 코드는 **PHP 7.4 와 8.x 모두**에서 동작 (composer platform 7.4) — `str_ends_with`, `match`, named args, 생성자 프로모션 금지. Roundcube 플러그인도 로컬 테스트를 위해 7.4 호환.
- 추가 비용 0원, 새 composer 의존성 추가 금지 (테스트도 순수 PHP 스크립트).
- 메일 기능은 **기본 OFF**. `docker compose up -d` (profile 없음) 와 설정 `emMailUse=N` 상태에서 기존 인트라넷 동작이 바뀌면 안 됨.
- 메일 도메인 `devhong.shop`, 메일 호스트 `mail.devhong.shop`, 웹메일 `https://mail.devhong.shop`, 인트라넷 `https://intranet.devhong.shop`, 고정 IP `54.116.246.201`.
- 메일 주소 = `cUserId@메일도메인`. 메일함 비밀번호는 인트라넷 비밀번호와 무관한 랜덤 값.
- 인트라넷은 메일서버 설정 폴더(`./data/mail/config`)에 **쓰기 권한 없음**. 쓰기 가능한 건 `./data/mail/queue` 뿐.
- 마스터 비밀번호는 Roundcube 컨테이너 환경변수에만. 인트라넷·브라우저로 절대 안 감.
- 토큰 유효 60초, 1회용. 공유키 `cMailSsoKey` = 64자 hex, `config/mail.php` (기존 `config/secret.php` 는 건드리지 않음).
- 1차 외부 공개 포트 : 25, 80, 443 만. 993·465·587 은 호스트에 publish 하지 않음.
- 메모리 상한 : mailserver 700MB, roundcube 256MB. ClamAV·POP3·SpamAssassin·Amavis 끔.
- 메일함 1인 5GB, 첨부 1통 최대 25MB (Postfix 메시지 한도는 base64 여유 포함 36700160 바이트).
- 사용 중지 시 메일 데이터 **보존**, 다시 사용 시 예전 메일 그대로.
- 1차는 본인 주소로만 발송 (Roundcube `identities_level = 3` : 신원 1개, 주소 변경 불가).
- 코드 주석·화면 문구는 한국어, 기존 헝가리안 표기(`cXxx`, `nXxx`, `aXxx`, `emXxx`) 따름.
- 서버에서만 확인 가능한 단계(Task 1, 6, 7)는 **Lightsail 서버 SSH 가 필요** — 실행자가 접속 권한이 없으면 사용자에게 명령을 전달하고 결과를 받아서 진행.

## Review Focus

1. **토큰 재사용·변조·만료** — 같은 링크를 두 번 열거나, 61초 뒤 열거나, 한 글자 바꾼 토큰 → 전부 로그인 거부. (Task 2, Task 5 테스트)
2. **다른 도메인/다른 사람 주소가 든 토큰** — 공유키가 같아도 `@devhong.shop` 이 아닌 주소면 거부. (Task 5 테스트)
3. **큐 파일에 이상한 값** — `../`, 다른 도메인, 공백·개행, `add`/`del` 외 동작 → cron 스크립트가 처리하지 않고 `failed/` 로 옮김. 계정 파일은 그대로. (Task 3 테스트)
4. **메일 주소로 못 쓰는 기존 아이디** (`.abc`, `abc.`, `a..b`) — 일괄 생성 시 건너뛰고 목록 표시, 신규 등록은 거부. (Task 1, Task 4 테스트)
5. **메일 기능 OFF 상태** — `/mail/go` 직접 접근 시 안내 후 메인으로, 메뉴 안 보임, 직원 저장 시 큐 파일 안 생김. (Task 4 테스트)

---

## 파일 구조

| 파일 | 역할 |
|---|---|
| `tests/bootstrap.php` (새) | 오토로드 + `t_eq()`/`t_true()` 단언, 실패 시 exit 1 |
| `tests/run.sh` (새) | `tests/**/*_test.php` 전부 실행 |
| `app/mail/MailAddress.php` (새) | 아이디 → 메일 주소 규칙 |
| `app/mail/MailQueue.php` (새) | 큐 폴더에 add/del 요청 파일 쓰기 |
| `app/mail/MailSso.php` (새) | 1회용 토큰 생성 |
| `app/mail/MailController.php` (새) | `/mail/go` |
| `app/func/CommonClass.php` (수정) | `opensslEncrypt2/Decrypt2` 에 키 인자 추가 |
| `app/variables/site.php` (수정) | `cMailSsoKey` 읽기 |
| `app/admin/SettingModel.php` (수정) | 메일 설정 키 3개 |
| `app/admin/AdminController.php` (수정) | 설정 저장, 직원 저장 시 큐, 일괄 생성 |
| `app/member/MemberModel.php` (수정) | `getActiveUserIds()` |
| `tpl/pc/admin/setting.php` (수정) | 메일 설정 칸 + 일괄 생성 버튼 |
| `tpl/pc/inc/header.php` (수정) | "메일" 메뉴 (새 탭) |
| `docker/roundcube/plugins/intranet_sso/intranet_sso.php` (새) | Roundcube 플러그인 (훅) |
| `docker/roundcube/plugins/intranet_sso/IntranetSsoToken.php` (새) | 토큰 검증 (Roundcube 없이 테스트 가능) |
| `docker/roundcube/config/intranet.php` (새) | Roundcube 추가 설정 |
| `docker/mailserver/` (새) | `mailserver.env`, `rspamd/override.d/ratelimit.conf`, `dovecot-master-allow.sh`(user-patches) |
| `docker/mail-queue.sh` (새) | 호스트 cron : 큐 처리 |
| `docker/mail-setup.sh` (새) | 호스트 1회 : 키·DB·마스터 계정·DKIM 생성 |
| `docker-compose.yml`, `docker/entrypoint.sh`, `.env.sample`(있으면), `README.md` (수정) | |

---

### Task 1: [스파이크·서버] 마스터 계정 SMTP 발송 시 위장 방지 동작 확인

설계서 6-3 의 ⚠ 항목. 결과에 따라 Task 5·6 의 SMTP 방식이 정해진다. **버리는 실험** — 결과만 남긴다.

**Files:**
- Create (서버 임시): `/tmp/dms-spike/compose.yml`
- Modify: 이 계획서 Task 1 하단 "결과" 칸

- [ ] **Step 1: 서버에 임시 docker-mailserver 실행**
  이미지 버전을 하나 정해 고정(예: `ghcr.io/docker-mailserver/docker-mailserver:15.x` 최신 패치) — 이 버전을 Task 6 에서도 그대로 사용. env : `SPOOF_PROTECTION=1`, `ENABLE_RSPAMD=1`, `ENABLE_CLAMAV=0`, `SSL_TYPE=self-signed` 또는 `manual`(테스트용 자체 인증서), 도메인 `devhong.shop`. 포트는 publish 하지 않음.
- [ ] **Step 2: 계정 2개와 마스터 1개 생성**
  `setup email add a@devhong.shop`, `setup email add b@devhong.shop`, `setup dovecot-master add rcmaster`.
- [ ] **Step 3: 컨테이너 안에서 SMTP 인증 시험** (`swaks` 를 임시 컨테이너나 mailserver 안에서 실행)
  - (a) `a@devhong.shop*rcmaster` 로 465 인증, `MAIL FROM:<a@devhong.shop>` → **기대: 수락**
  - (b) 같은 인증, `MAIL FROM:<b@devhong.shop>` → **기대: 거부** (`Sender address rejected: not owned by user`)
  - (c) IMAP 993 에 `a@devhong.shop*rcmaster` 로그인 → 성공, a 메일함인지 확인
- [ ] **Step 4: 결과 기록 후 정리**
  (a)(b) 가 기대대로면 **방식 M (마스터 SMTP 인증)**. 아니면 **방식 N (내부망 무인증 발송)**: Roundcube IP 만 `PERMIT_DOCKER=none` + Postfix `mynetworks` 에 `172.30.0.10/32` 추가, 위장 방지는 Task 5 플러그인의 `message_before_send` 훅에서 From/봉투 주소 = 로그인 주소 강제. `docker compose down -v`, `/tmp/dms-spike` 삭제.

**결과:** 방식 M (마스터 SMTP 인증) 확정. 이미지 `ghcr.io/docker-mailserver/docker-mailserver:15.1.0`.
별도 임시 컨테이너 대신 실제 배포(2026-12-09)의 roundcube 컨테이너(172.30.0.10)에서 시험 :
(a) `test@devhong.shop*rcmaster` 인증 + `MAIL FROM:<test@devhong.shop>` → 250 수락,
(b) 같은 인증 + `MAIL FROM:<hong@devhong.shop>` → RCPT 단계 553 거부,
(c) 웹메일 자동 로그인으로 test 메일함 열림 확인.

---

### Task 2: 테스트 도구 + 메일 주소 규칙 + 토큰 생성

**Files:**
- Create: `tests/bootstrap.php`, `tests/run.sh`, `tests/mail/address_test.php`, `tests/mail/sso_test.php`
- Create: `app/mail/MailAddress.php`, `app/mail/MailSso.php`
- Modify: `app/func/CommonClass.php` (`opensslEncrypt2`, `opensslDecrypt2`), `app/variables/site.php`

**Interfaces:**
- Produces:
  - `App\mail\MailAddress::isValidLocal(string $cUserId): bool` — `^[a-z0-9_]+(\.[a-z0-9_]+)*$` 이고 3~30자
  - `App\mail\MailAddress::toAddress(string $cUserId, string $cDomain): string` — 유효하지 않으면 `''`
  - `CommonClass::opensslEncrypt2($str, string $cKey = ''): string` / `opensslDecrypt2($str, string $cKey = ''): string` — `$cKey` 가 빈 문자열이면 지금처럼 `site.cSecretKey` 사용 (기존 호출부 변경 없음)
  - `App\mail\MailSso::makeToken(int $nUserNo, string $cEmail, string $cName, string $cKey, int $nNow): string` — 페이로드 JSON `{"n":회원번호,"e":메일,"nm":이름,"x":$nNow+60,"r":16바이트 hex 랜덤}` 을 `opensslEncrypt2($json, $cKey)`. 키가 64자 hex 가 아니면 `''`.
  - `site.php` 의 `'cMailSsoKey'` — `config/mail.php` 가 있으면 그 반환 문자열, 없으면 `''`
  - `tests/bootstrap.php` : `t_eq($actual, $expected, string $cMsg)`, `t_true($bVal, string $cMsg)`, 끝에서 실패 수 > 0 이면 exit 1

- [ ] **Step 1: 실패하는 테스트 작성** — `tests/mail/address_test.php`
```php
t_true( MailAddress::isValidLocal('hong'), '일반 아이디' );
t_true( MailAddress::isValidLocal('kim.cs_01'), '점·밑줄 포함' );
t_true( !MailAddress::isValidLocal('.hong'), '점으로 시작' );
t_true( !MailAddress::isValidLocal('hong.'), '점으로 끝' );
t_true( !MailAddress::isValidLocal('a..b'), '연속 점' );
t_true( !MailAddress::isValidLocal('ab'), '3자 미만' );
t_true( !MailAddress::isValidLocal('Hong'), '대문자' );
t_eq( MailAddress::toAddress('hong', 'devhong.shop'), 'hong@devhong.shop', '주소 조합' );
t_eq( MailAddress::toAddress('hong.', 'devhong.shop'), '', '잘못된 아이디는 빈 값' );
```
  `tests/mail/sso_test.php`
```php
$cKey = str_repeat('ab', 32);
$cTok = MailSso::makeToken(7, 'hong@devhong.shop', '홍길동', $cKey, 1000);
$aP   = json_decode( CommonClass::opensslDecrypt2($cTok, $cKey), true );
t_eq( $aP['n'], 7, '회원번호' );  t_eq( $aP['e'], 'hong@devhong.shop', '메일' );
t_eq( $aP['nm'], '홍길동', '이름' ); t_eq( $aP['x'], 1060, '만료 = 지금+60' );
t_eq( strlen($aP['r']), 32, '랜덤 32자 hex' );
t_true( MailSso::makeToken(7, 'hong@devhong.shop', '홍', $cKey, 1000) !== $cTok, '매번 다른 토큰' );
t_eq( CommonClass::opensslDecrypt2($cTok, str_repeat('cd', 32)), '', '다른 키로는 복호화 불가' );
t_eq( MailSso::makeToken(7, 'hong@devhong.shop', '홍', 'short', 1000), '', '잘못된 키' );
```
- [ ] **Step 2: 실행해서 실패 확인** — `sh tests/run.sh` → `Class 'App\mail\MailAddress' not found` 로 FAIL
- [ ] **Step 3: 구현** — 위 Interfaces 그대로. `opensslEncrypt2/Decrypt2` 는 `$cKey === '' ? site 키 : $cKey` 한 줄 분기만 추가.
- [ ] **Step 4: 통과 확인** — `sh tests/run.sh` → 전부 PASS, exit 0. 로그인·로그아웃이 그대로 되는지 로컬 화면에서 한 번 확인(기존 쿠키 경로 회귀).
- [ ] **Step 5: 커밋** — `git commit -m "Hong 메일 주소 규칙과 웹메일 자동 로그인 토큰 추가"`

---

### Task 3: 계정 요청 큐 (인트라넷 쓰기 + 호스트 cron 처리)

**Files:**
- Create: `app/mail/MailQueue.php`, `docker/mail-queue.sh`, `tests/mail/queue_test.php`, `tests/mail/queue_script_test.sh`

**Interfaces:**
- Consumes: `MailAddress::toAddress`
- Produces:
  - `App\mail\MailQueue::__construct(string $cDir)` ; `MailQueue::defaultDir(): string` = 프로젝트 루트 `/mailqueue/`
  - `MailQueue::request(string $cAction, string $cEmail): bool` — `$cAction` 은 `add`/`del` 만, 주소는 `filter_var(FILTER_VALIDATE_EMAIL)`. 파일명 `{YmdHis}_{8자 hex}.json`, `.tmp` 로 쓴 뒤 `rename` (원자적). 내용 `{"action":"add","email":"..."}`.
  - `docker/mail-queue.sh` — 환경변수 `QUEUE_DIR`, `ACCOUNTS_FILE`(`./data/mail/config/postfix-accounts.cf`), `MAIL_DOMAIN`, `DMS`(기본 `docker exec mailserver setup`). `*.json` 을 이름순 처리:
    - 검증 실패(동작이 add/del 아님, 주소가 `^[a-z0-9_]+(\.[a-z0-9_]+)*@도메인$` 아님) → `failed/` 로 이동, 로그
    - `add` → `openssl rand -hex 24` 비밀번호로 `$DMS email add 주소 비번` (이미 있으면 성공 취급) → `$DMS quota set 주소 5G` → 파일 삭제
    - `del` → `ACCOUNTS_FILE` 에서 `^주소|` 로 시작하는 줄만 제거(임시 파일 + `mv`, `flock`) → 파일 삭제. **메일함 폴더는 건드리지 않음** (`setup email del` 사용 금지 — 데이터 삭제 위험)
    - 동시 실행 방지 `flock -n`

- [ ] **Step 1: 실패하는 테스트 작성**
  `queue_test.php` (임시 폴더 사용)
```php
$q = new MailQueue($cTmp);
t_true( $q->request('add', 'hong@devhong.shop'), 'add 요청' );
$aF = glob($cTmp.'/*.json');  t_eq( count($aF), 1, '파일 1개' );
t_eq( json_decode(file_get_contents($aF[0]), true), ['action'=>'add','email'=>'hong@devhong.shop'], '내용' );
t_eq( count(glob($cTmp.'/*.tmp')), 0, '임시 파일 안 남음' );
t_true( !$q->request('drop', 'hong@devhong.shop'), '모르는 동작 거부' );
t_true( !$q->request('add', "a@b.c\nrm"), '개행 거부' );
```
  `queue_script_test.sh` — `DMS="echo DMS"` 로 실제 docker 없이 실행. 준비 : 계정 파일에 `hong@devhong.shop|{SHA512-CRYPT}x` 와 `kim@devhong.shop|{SHA512-CRYPT}y`, 큐에 `del hong`, `add lee`, `add ../x@devhong.shop`, `add evil@gmail.com`, `{"action":"rm","email":"kim@devhong.shop"}`. 기대 :
  - 계정 파일에 kim 줄만 남음 (hong 제거, kim 유지)
  - 출력에 `DMS email add lee@devhong.shop` 와 `DMS quota set lee@devhong.shop 5G`
  - `failed/` 에 3개, 큐 폴더 `*.json` 0개
- [ ] **Step 2: 실패 확인** — `sh tests/run.sh` → FAIL (클래스·스크립트 없음)
- [ ] **Step 3: 구현** — Interfaces 그대로
- [ ] **Step 4: 통과 확인** — `sh tests/run.sh` (run.sh 가 `*_test.sh` 도 실행) → PASS
- [ ] **Step 5: 커밋** — `"Hong 메일 계정 요청 큐와 서버 처리 스크립트 추가"`

---

### Task 4: 인트라넷 화면 — 설정, `/mail/go`, 메뉴, 직원 저장 연동, 일괄 생성

**Files:**
- Create: `app/mail/MailController.php`, `tests/mail/controller_logic_test.php`
- Modify: `app/admin/SettingModel.php` (`$aDefault`), `app/admin/AdminController.php` (`settingProc`, `memberProc`, 새 `mailBulkCreate`), `app/member/MemberModel.php`, `tpl/pc/admin/setting.php`, `tpl/pc/inc/header.php`

**Interfaces:**
- Consumes: `MailAddress`, `MailSso::makeToken`, `MailQueue`, `site.cMailSsoKey`
- Produces:
  - 설정 키 (기본값) : `emMailUse` = `'N'`, `cMailDomain` = `''`, `cWebmailUrl` = `''`
  - `App\mail\MailAddress::planUseChange(string $cBefore, string $cAfter): string` — 사용 여부 변화 → `'add'`(N→Y) / `'del'`(Y→N) / `''` (순수 함수, 테스트 대상)
  - `MemberModel::getActiveUserIds(): array` — `emUse='Y'` 인 `cUserId` 목록
  - `GET /mail/go` (로그인 필수) → `{cWebmailUrl}/?_task=login&_action=sso&t={토큰}` 로 이동
  - `POST /admin/mailBulkCreate` (관리자, CSRF) → 큐에 add 일괄, 결과 alert : "요청 N건, 건너뛴 아이디: a., .b"

- [ ] **Step 1: 실패하는 테스트 작성** — `controller_logic_test.php`
```php
t_eq( MailAddress::planUseChange('N','Y'), 'add', '다시 사용' );
t_eq( MailAddress::planUseChange('Y','N'), 'del', '사용 중지' );
t_eq( MailAddress::planUseChange('Y','Y'), '', '변화 없음' );
```
- [ ] **Step 2: 실패 확인** — `sh tests/run.sh` → FAIL
- [ ] **Step 3: 구현**
  - `settingProc` : `emMailUse` Y/N, `cMailDomain` 은 도메인 형식(`^[a-z0-9-]+(\.[a-z0-9-]+)+$`), `cWebmailUrl` 은 `https://` 로 시작하는 URL, 끝 `/` 제거. `emMailUse=Y` 인데 도메인·URL 이 비면 거부.
  - `memberProc` 등록 : 아이디 검증을 `MailAddress::isValidLocal` 로 교체 (메일 OFF 여도 적용 — 설계서 6-2). 등록 성공 후 메일 ON 이면 `request('add', ...)`.
  - `memberProc` 수정 : `planUseChange($aTarget['emUse'], $aIn['emUse'])` 결과가 있고 메일 ON 이면 해당 요청.
  - 큐 쓰기 실패는 저장을 막지 않음 — alert 문구에 "메일 계정 반영 실패, 일괄 생성 버튼으로 다시 시도" 추가.
  - 메일 ON 일 때 저장 alert 에 "메일 계정은 1분 안에 반영됩니다." 추가.
  - `MailController::go` : `checkLogin()` → 메일 OFF 면 `alertMove('메일 기능이 꺼져 있습니다.', '/')` → `cMailSsoKey` 없으면 `alertMove('메일 설정이 끝나지 않았습니다. 관리자에게 문의하세요.', '/')` → 주소 못 만들면 `alertMove('이 아이디로는 회사 메일을 쓸 수 없습니다. 관리자에게 문의하세요.', '/')` → 토큰 생성 → `moveUrl`. 응답 헤더 `Referrer-Policy: no-referrer`, `Cache-Control: no-store`.
  - `header.php` : `$setting['emMailUse']=='Y'` 일 때만 메신저 아래에 `<a href="/mail/go" target="_blank" rel="noopener">` "메일" (`fa-envelope`).
  - `setting.php` : "메일" 구역 — 사용 여부, 도메인, 웹메일 주소, 일괄 생성 버튼(메일 ON 일 때만), 안내문 "직원 등록·사용 중지는 1분 안에 메일 계정에 반영됩니다".
- [ ] **Step 4: 통과 확인** — `sh tests/run.sh` PASS. 로컬 화면 확인 (Review Focus 5) :
  - 메일 OFF : 메뉴 없음, `/mail/go` → "메일 기능이 꺼져 있습니다." 후 메인, 직원 저장 시 `mailqueue/` 에 파일 안 생김
  - 메일 ON + 키 없음 : `/mail/go` → 설정 안내
  - 메일 ON + 로컬 `config/mail.php` : `/mail/go` 이동 주소에 `_action=sso&t=` 포함, 직원 사용 중지 → `mailqueue/` 에 del 파일, `ab.` 같은 아이디 등록 거부, 일괄 생성 결과 문구
- [ ] **Step 5: 커밋** — `"Hong 인트라넷 메일 메뉴·설정·직원 계정 연동 추가"`

---

### Task 5: Roundcube 플러그인 `intranet_sso`

**Files:**
- Create: `docker/roundcube/plugins/intranet_sso/IntranetSsoToken.php`, `docker/roundcube/plugins/intranet_sso/intranet_sso.php`, `docker/roundcube/config/intranet.php`, `tests/mail/rc_token_test.php`

**Interfaces:**
- Consumes: Task 2 토큰 형식 (AES-256-CBC + HMAC-SHA256, base64url, 레이아웃 `mac(32)|iv(16)|enc`, 같은 hex 키)
- Produces:
  - `IntranetSsoToken::verify(string $cToken, string $cKey, string $cDomain, int $nNow): ?array` — 복호화 실패·`x < $nNow`·`e` 가 `@$cDomain` 으로 안 끝남·필수 키 없음 → `null`, 성공 → `['n'=>int,'e'=>string,'nm'=>string,'r'=>string]`. 인트라넷 코드를 include 하지 않는 **독립 구현** (Roundcube 컨테이너엔 인트라넷 소스 없음).
  - Roundcube 환경변수 : `MAIL_SSO_KEY`, `MAIL_DOMAIN`, `MAIL_MASTER_USER`, `MAIL_MASTER_PASSWORD`, `INTRANET_URL`
  - Roundcube DB 테이블 `intranet_sso_nonce (cNonce CHAR(32) PK, nExpire INT)` — Task 6 setup 스크립트가 생성

- [ ] **Step 1: 실패하는 테스트 작성** — `rc_token_test.php` (인트라넷 `MailSso` 로 만들고 플러그인 클래스로 검증 → 두 구현 호환 확인)
```php
$k = str_repeat('ab', 32);
$t = MailSso::makeToken(7, 'hong@devhong.shop', '홍길동', $k, 1000);
$a = IntranetSsoToken::verify($t, $k, 'devhong.shop', 1030);
t_eq( $a['e'], 'hong@devhong.shop', '정상' );  t_eq( $a['nm'], '홍길동', '이름' );
t_eq( IntranetSsoToken::verify($t, $k, 'devhong.shop', 1061), null, '만료' );
t_eq( IntranetSsoToken::verify(substr($t,0,-2).'AA', $k, 'devhong.shop', 1030), null, '변조' );
t_eq( IntranetSsoToken::verify($t, str_repeat('cd',32), 'devhong.shop', 1030), null, '다른 키' );
$t2 = MailSso::makeToken(7, 'evil@gmail.com', 'x', $k, 1000);
t_eq( IntranetSsoToken::verify($t2, $k, 'devhong.shop', 1030), null, '다른 도메인' );
t_eq( IntranetSsoToken::verify('', $k, 'devhong.shop', 1030), null, '빈 토큰' );
```
- [ ] **Step 2: 실패 확인** — `sh tests/run.sh` → FAIL
- [ ] **Step 3: `IntranetSsoToken` 구현** → `sh tests/run.sh` PASS
- [ ] **Step 4: `intranet_sso.php` 구현** (Roundcube `rcube_plugin`, 훅) :
  - `startup` : `_task=login&_action=sso` 이면 `action=login` 으로 바꿈. 로그인 안 된 상태로 일반 로그인 화면에 오면 "인트라넷에서 메일 메뉴를 눌러 열어주세요" + `INTRANET_URL` 링크만 표시 (로그인 폼 숨김).
  - `authenticate` : SSO 요청이 아니면 `abort=true`. `verify()` 성공 + nonce `INSERT` 성공(중복키면 재사용 → 실패) 시 `user=실제 주소`, `pass=MAIL_MASTER_PASSWORD`, `cookiecheck=false`, `valid=true`. 만료 nonce 는 같은 요청에서 `DELETE ... WHERE nExpire < now`.
  - `storage_connect` : `user` 를 `주소*MAIL_MASTER_USER` 로 바꿈 → Roundcube 사용자 행은 실제 주소로 생성됨.
  - `smtp_connect` : Task 1 결과 **M** 이면 `smtp_user=주소*마스터`, `smtp_pass=마스터 비번`. **N** 이면 `smtp_user=''`(무인증) + `message_before_send` 에서 From·봉투 주소가 로그인 주소가 아니면 발송 중단.
  - `user_create` : `user_name = 토큰 nm`, `user_email = 주소` (세션에 잠시 보관한 토큰 값 사용).
  - 실패 시 화면 문구 : "자동 로그인에 실패했습니다. 인트라넷에서 메일 메뉴를 다시 눌러주세요."
- [ ] **Step 5: `config/intranet.php`** : `plugins += ['intranet_sso','archive','zipdownload','markasjunk']`, `language='ko_KR'`, `skin='elastic'`, `identities_level=3`, `session_lifetime=120`, `imap_host='ssl://mailserver:993'`, `smtp_host='ssl://mailserver:465'`, `imap_conn_options`/`smtp_conn_options` 의 `peer_name='mail.devhong.shop'`, `max_message_size='25M'`, `login_autocomplete=0`.
- [ ] **Step 6: 커밋** — `"Hong Roundcube 인트라넷 자동 로그인 플러그인 추가"`
  (실제 Roundcube 위 동작 검증은 Task 7)

---

### Task 6: Docker 구성 + 서버 1회 설정 스크립트 + 문서

**Files:**
- Modify: `docker-compose.yml`, `docker/entrypoint.sh`, `README.md`, `.gitignore`(필요 시)
- Create: `docker/mailserver/mailserver.env`, `docker/mailserver/rspamd/override.d/ratelimit.conf`, `docker/mailserver/user-patches.sh`, `docker/mail-setup.sh`

**Interfaces:**
- Consumes: Task 1 이미지 태그·방식 M/N, Task 3 `mail-queue.sh`, Task 5 플러그인·설정
- Produces: `docker compose --profile mail up -d` 로 4개 컨테이너 기동, `127.0.0.1:8081` 에 Roundcube

- [ ] **Step 1: compose 수정**
  - 네트워크 `mailnet` 서브넷 `172.30.0.0/24`. roundcube 고정 IP `172.30.0.10`. app·db·mailserver·roundcube 모두 연결 (app·db 는 기존 기본 네트워크도 유지).
  - `app` : 볼륨 `./data/mail/queue:/var/www/intranet/mailqueue` 추가 (profile 없이도 마운트 — 빈 폴더라 무해).
  - `mailserver` (profile `mail`) : Task 1 태그, `hostname: mail.devhong.shop`, `env_file: docker/mailserver/mailserver.env`, 포트 **`25:25` 만**, 볼륨 `./data/mail/{mail-data,mail-state,mail-logs,config}`, `/etc/letsencrypt:/etc/letsencrypt:ro`, `user-patches.sh`·`ratelimit.conf` ro, `mem_limit: 700m`, `restart: unless-stopped`, `stop_grace_period: 1m`.
  - `roundcube` (profile `mail`) : 버전 고정 apache 이미지, `127.0.0.1:8081:80`, DB 는 `db` 의 `roundcube` DB, env (`ROUNDCUBEMAIL_DB_*`, `ROUNDCUBEMAIL_UPLOAD_MAX_FILESIZE=25M`, `MAIL_*`, `INTRANET_URL`) 은 `.env` 에서, 플러그인 폴더·`intranet.php` ro 마운트, `mem_limit: 256m`.
- [ ] **Step 2: `mailserver.env`** : `ENABLE_RSPAMD=1`, `ENABLE_OPENDKIM=0`, `ENABLE_OPENDMARC=0`, `ENABLE_POLICYD_SPF=0`, `ENABLE_AMAVIS=0`, `ENABLE_SPAMASSASSIN=0`, `ENABLE_CLAMAV=0`, `ENABLE_POP3=0`, `ENABLE_FAIL2BAN=1`, `ENABLE_QUOTAS=1`, `SPOOF_PROTECTION=1`, `SSL_TYPE=letsencrypt`, `POSTMASTER_ADDRESS=postmaster@devhong.shop`, `POSTFIX_MESSAGE_SIZE_LIMIT=36700160`, `PERMIT_DOCKER=none`, `ONE_DIR=1`, `TZ=Asia/Seoul`. (방식 N 이면 user-patches 로 `mynetworks` 에 `172.30.0.10/32` 추가)
- [ ] **Step 3: `user-patches.sh`** : Dovecot 마스터 passdb 에 `allow_nets=172.30.0.10/32` 추가, Fail2ban `ignoreip` 에 `172.30.0.10` 추가. `ratelimit.conf` : `rates { user = "200 / 1h"; }`.
- [ ] **Step 4: `docker/mail-setup.sh`** (서버에서 1회, 재실행해도 안전) :
  1. `data/config/mail.php` 없으면 `openssl rand -hex 32` 키로 `<?php return '키';` 작성 (uid 33, 640), `.env` 에 `MAIL_SSO_KEY` 없으면 같은 값 추가
  2. `.env` 에 `MAIL_MASTER_USER=rcmaster`, `MAIL_MASTER_PASSWORD`(랜덤), `ROUNDCUBE_DB_PASSWORD`(랜덤) 없으면 추가
  3. `docker exec db mariadb -uroot` 로 `roundcube` DB·계정 생성, `intranet_sso_nonce` 테이블 생성
  4. mailserver 기동 대기 후 `setup dovecot-master add rcmaster <비번>`, `setup config dkim domain devhong.shop`, `setup alias add postmaster@devhong.shop hong@devhong.shop`, `abuse@` 동일
  5. 스왑 없으면 `/swapfile` 2GB 생성·`/etc/fstab` 등록 (sudo 필요 안내)
  6. DKIM 공개키·필요한 DNS 레코드 전체(설계서 7장)를 화면에 출력, cron 줄 안내 `* * * * * cd /경로 && sh docker/mail-queue.sh >> data/mail/mail-logs/queue.log 2>&1`
- [ ] **Step 5: `entrypoint.sh`** : `mkdir -p "$APP/mailqueue"` 하고 chown 대상에 추가.
- [ ] **Step 6: README** : "회사 메일 (선택)" 절 — AWS 신청(사용 사례 문구는 설계서 대화 참고), Lightsail 방화벽(25·80·443 만), DNS, 서버 nginx 두 도메인 + certbot, `HTTP_BIND=127.0.0.1`, `mail-setup.sh`, `--profile mail up -d`, cron, 관리자 화면 설정 순서, **AWS 거절 시 Brevo 중계** 전환법(`DEFAULT_RELAY_HOST=[smtp-relay.brevo.com]:587`, `RELAY_USER`, `RELAY_PASSWORD`, SPF `include:spf.brevo.com`, Brevo 도메인 인증 레코드).
- [ ] **Step 7: 로컬 확인** — `docker compose config` (docker 있는 환경) 또는 YAML 검증 : profile 없는 서비스 목록 = app, db 그대로. `sh -n docker/mail-setup.sh docker/mail-queue.sh` 문법 OK. `sh docker/make-package.sh` 결과 zip 에 `docker/mailserver`, `docker/roundcube` 포함 확인.
- [ ] **Step 8: 커밋** — `"Hong 메일서버·웹메일 Docker 구성과 설치 스크립트 추가"`

---

### Task 7: [서버] 배포와 완료 기준 확인

**사용자 작업 선행** : AWS 신청 결과, DNS 등록(설계서 7장), certbot 으로 `intra`/`mail` 인증서.

- [ ] **Step 1: 배포** — 서버에서 `git pull` → `sh docker/mail-setup.sh` → 출력된 DNS(DKIM, DMARC) 등록 → `docker compose --profile mail up -d --build` → cron 등록 → 관리자 설정에서 메일 ON(도메인 `devhong.shop`, 웹메일 `https://mail.devhong.shop`) → 일괄 생성
- [ ] **Step 2: 메모리** — `free -m`, `docker stats --no-stream` : 스왑 활성, 컨테이너 상한 이내
- [ ] **Step 3: 설계서 8장 체크** (각 결과를 이 계획서에 기록)
  - mail-tester.com 9/10 이상
  - Gmail·네이버 송수신, 한글 제목·첨부(20MB) 정상, 받은편지함 도착
  - 직원 A 로 인트라넷 → 메일 → A 메일함 / 같은 주소 다시 열기 → 거부 / 61초 뒤 → 거부
  - Roundcube 로그인 화면 직접 접속 → 로그인 폼 없음
  - 신원 화면에서 주소 변경 불가, B 주소로 보내기 시도(swaks 내부) → 거부
  - 직원 사용 중지 → 1분 안에 메일 로그인 불가 / 다시 사용 → 예전 메일 그대로
  - 외부에서 `swaks --to someone@gmail.com --server mail.devhong.shop` 무인증 → `Relay access denied`
  - 외부에서 993·465·587 접속 → 연결 안 됨
  - `docker compose up -d` (profile 없이) 재기동 → 인트라넷 정상
- [ ] **Step 4: 문제 기록·수정 후 커밋** — `"Hong 사내 메일 배포 확인 결과 기록"`

**배포 확인 결과 (2026-12-09):**
- 확인됨 : DNS(MX·SPF·DKIM 2조각·DMARC·A) 조회 정상 / mail.devhong.shop 인증서(전용, 자동 갱신) / 컨테이너 4개 실행, 25 는 IPv4 만 / cron 등록 / 일괄 생성 4명(admin·test·test1·test2) / 메뉴 "메일" 자동 로그인 / 사내 송수신 / Gmail → 사내 수신 / 남의 주소로 발송 553 거부 / 외부에서 110·143·465·587·993·995·4190·3307·8080·8081·8082 닫힘
- 배포 중 발견 : 앱 이미지를 다시 빌드하지 않으면 큐 폴더가 root 소유라 일괄 생성 실패 → `docker compose up -d --build app` 로 해결, README 에 대처 안내 추가
- 배포 중 발견 : 가비아 SPF 값 앞에 탭 문자가 들어가 무효 → 다시 입력해 해결
- 남음 : AWS 25번 발송 제한 해제·PTR 승인 후 외부 발송(Gmail·네이버), mail-tester.com 점수, 20MB 첨부, 사용 중지/재사용 반영, 토큰 재사용·61초 거부 확인. 거절 시 Brevo 중계
