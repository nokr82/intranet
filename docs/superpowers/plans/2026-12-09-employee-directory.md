# 직원 디렉터리(조직도) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 모든 직원이 부서·직급·연락처·담당 업무·프로필로 동료를 검색·열람하는 "직원 디렉터리" 메뉴를 만든다.

**Architecture:** `TBL_MEMBER` 에 `cDuty`·`cIntro`·`cPhoto` 칸을 더하고, 새 `app/directory` 모듈(컨트롤러·모델·순수 함수 정책·사진 저장 도우미)이 목록과 사진을 보낸다. 본인 프로필 수정은 `/mypage/profileProc`, 관리자 수정은 기존 사용자 관리 폼에 붙인다. 메신저 대화 시작 기능은 넣지 않는다 (사용자 결정).

**Tech Stack:** PHP 7.4 (프레임워크 없음, PSR-4 `App\` → `app/`), MariaDB/MySQL 5.7, AdminLTE 3 + Bootstrap 4 + jQuery, 자체 테스트 도구(`tests/bootstrap.php` 의 `t_eq`/`t_true`)

**Spec:** `docs/superpowers/specs/2026-12-09-employee-directory-design.md`

## Global Constraints

- 주석·문구는 모두 한국어. 명명 규칙 : 컬럼 접두어 n(정수) c(문자) tx(긴글) em(enum) dt(일시), 변수도 같은 헝가리안 표기(`$aRow`, `$cName`, `$nIdx`)
- 칸 : `cDuty VARCHAR(200) NOT NULL DEFAULT ''`, `cIntro VARCHAR(200) NOT NULL DEFAULT ''`, `cPhoto VARCHAR(100) NOT NULL DEFAULT ''`
- schema.sql 은 여러 번 실행해도 안전해야 함. 기존 DB 용 ALTER 는 `information_schema.COLUMNS` 확인 + `PREPARE`/`EXECUTE` (MySQL 5.7 호환, `ADD COLUMN IF NOT EXISTS` 금지)
- 사진 : `files/profile/` 저장, `CommonClass::uploadImage( $aFile, $cDir, 'profile' )` 사용, `/directory/photo?nIdx=` 로 로그인한 사람에게만 전달
- 연락처 규칙 : `^[0-9\-+ ]{1,20}$` (빈 값 허용). 담당 업무·소개는 각 200자 이하
- 목록 대상 : `emUse = 'Y'` 인 회원만. 부서 없음·사용 중지 부서 소속은 "부서 미지정" 으로 맨 뒤
- 모든 출력은 `CommonClass::h()` 로 이스케이프, 모든 변경 요청은 `checkPost()` (POST + CSRF)
- 프로필 저장은 로그인한 본인 번호(`member.nIdx`)로만. 요청 값의 회원 번호 사용 금지
- 메신저 코드(`app/chat`, `tpl/pc/chat`)는 수정하지 않음
- 커밋 메시지는 기존처럼 `Hong ` 으로 시작하는 한국어 한 줄 + `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`

## Review Focus

1. 검색어에 `%`, `_`, `'`, HTML 태그가 들어온 경우 → 글자 그대로 검색되고 SQL 오류·XSS 없음 (Task 1 `cleanKeyword` 테스트 + Task 3 에서 `addcslashes`+`escapeString`)
2. 담당 업무·소개에 `<script>` 등 HTML 이 저장된 경우 → 카드·모달·폼에서 글자로 보임 (모달은 jQuery `.text()` 로 채움, `.html()` 금지 — Task 3 수동 확인 항목)
3. 사진 파일이 DB 에는 있는데 디스크에서 지워진 경우, 또는 `cPhoto` 에 `../` 가 들어간 경우 → `/directory/photo` 가 404, 화면은 이니셜 아바타 (Task 3 `ProfilePhoto::path` 테스트)
4. 한글 이름 이니셜 (예: "홍길동" → "홍"), 빈 이름 → "?" (Task 1 `initial` 테스트)
5. 임시 비밀번호 상태에서 `/mypage/profileProc` 호출 → 저장되지 않고 `/mypage` 로 이동 (Task 4 수동 확인, `forcePassChange` 허용 목록에 넣지 않음)

---

### Task 1: ProfilePolicy (순수 함수) + 테스트

**Files:**
- Create: `app/directory/ProfilePolicy.php`
- Test: `tests/directory/profile_policy_test.php`

**Interfaces:**
- Produces (모두 `public static`, 네임스페이스 `App\directory`):
  - `ProfilePolicy::checkProfile( String $cPhone, String $cDuty, String $cIntro ) : String` — 오류 문구, 통과면 `''`
  - `ProfilePolicy::cleanKeyword( $vKeyword ) : String` — 문자열 아니면 `''`, `strip_tags` + `trim`, 50자로 자름
  - `ProfilePolicy::initial( String $cName ) : String` — 첫 글자(`mb_substr`), 공백뿐이면 `'?'`
  - `ProfilePolicy::deptLabel( Array $aRow ) : String` — `$aRow['cDeptName']` 이 비어 있지 않고 `$aRow['emDeptUse'] == 'Y'` 면 부서명, 아니면 `'부서 미지정'`
  - 상수 `ProfilePolicy::MAX_TEXT = 200`, `ProfilePolicy::NO_DEPT = '부서 미지정'`

- [ ] **Step 1: 실패하는 테스트 작성** — `tests/directory/profile_policy_test.php`, 첫 줄 `require __DIR__.'/../bootstrap.php';`

```php
use App\directory\ProfilePolicy As P;

t_eq( P::checkProfile('010-1234-5678', '급여', '안녕하세요'), '', '정상 입력 통과' );
t_eq( P::checkProfile('', '', ''), '', '모두 빈 값 통과' );
t_eq( P::checkProfile('010-abc', '', ''), '연락처는 숫자와 - 만 입력해 주세요.', '연락처 문자 거절' );
t_eq( P::checkProfile(str_repeat('1', 21), '', ''), '연락처는 숫자와 - 만 입력해 주세요.', '연락처 21자 거절' );
t_eq( P::checkProfile('', str_repeat('가', 200), ''), '', '담당 업무 200자 통과' );
t_eq( P::checkProfile('', str_repeat('가', 201), ''), '담당 업무는 200자 이하로 입력해 주세요.', '담당 업무 201자 거절' );
t_eq( P::checkProfile('', '', str_repeat('가', 201)), '한 줄 소개는 200자 이하로 입력해 주세요.', '소개 201자 거절' );

t_eq( P::cleanKeyword(['x']), '', '배열 검색어 무시' );
t_eq( P::cleanKeyword('  <b>홍길동</b> '), '홍길동', '태그·공백 제거' );
t_eq( P::cleanKeyword("50%_'a"), "50%_'a", '특수문자는 그대로 (이스케이프는 모델 몫)' );
t_eq( mb_strlen( P::cleanKeyword(str_repeat('가', 60)) ), 50, '50자로 자름' );

t_eq( P::initial('홍길동'), '홍', '한글 이니셜' );
t_eq( P::initial('  kim'), 'k', '앞 공백 무시' );
t_eq( P::initial('   '), '?', '빈 이름' );

t_eq( P::deptLabel(['cDeptName' => '영업부', 'emDeptUse' => 'Y']), '영업부', '사용 중 부서' );
t_eq( P::deptLabel(['cDeptName' => '영업부', 'emDeptUse' => 'N']), '부서 미지정', '사용 중지 부서' );
t_eq( P::deptLabel(['cDeptName' => null, 'emDeptUse' => null]), '부서 미지정', '부서 없음' );
```

- [ ] **Step 2: 실패 확인** — Run: `php tests/directory/profile_policy_test.php` / Expected: `Class 'App\directory\ProfilePolicy' not found` 오류

- [ ] **Step 3: `app/directory/ProfilePolicy.php` 구현** — 문구는 테스트의 문자열 그대로. 길이는 `mb_strlen`.

- [ ] **Step 4: 통과 확인** — Run: `php tests/directory/profile_policy_test.php` / Expected: `결과: 통과 17 / 실패 0`

- [ ] **Step 5: 커밋**

```bash
git add app/directory/ProfilePolicy.php tests/directory/profile_policy_test.php
git commit -m "Hong 직원 디렉터리 입력 검증·검색어 정리 함수 추가"
```

---

### Task 2: DB 칸 추가 + 회원 조회에 새 칸 포함

**Files:**
- Modify: `sql/schema.sql` (TBL_MEMBER 정의 ~32-51행, 파일 끝)
- Modify: `app/member/MemberModel.php` (`getMember` SELECT)

**Interfaces:**
- Produces: `MemberModel::getMember( int $nIdx )` 결과에 `cDuty`, `cIntro`, `cPhoto` 키 추가 (→ BaseController 공유값 `member` 에도 들어감)

- [ ] **Step 1: TBL_MEMBER CREATE 에 칸 추가** — `cEmail` 바로 뒤에 Global Constraints 의 세 칸, COMMENT 는 '담당 업무' / '한 줄 소개' / '프로필 사진 파일명 (files/profile)'

- [ ] **Step 2: schema.sql 끝(초기 데이터 뒤)에 기존 DB 용 조건부 ALTER 추가** — 칸 하나당 아래 패턴, 섹션 주석 "기존 DB 보강 (칸이 없을 때만 추가)"

```sql
SET @c := (SELECT COUNT(1) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'TBL_MEMBER' AND COLUMN_NAME = 'cDuty');
SET @q := IF(@c = 0, 'ALTER TABLE `TBL_MEMBER` ADD COLUMN `cDuty` VARCHAR(200) NOT NULL DEFAULT '''' COMMENT ''담당 업무'' AFTER `cEmail`', 'SELECT 1');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
```

`cIntro` 는 `AFTER cDuty`, `cPhoto` 는 `AFTER cIntro`.

- [ ] **Step 3: `getMember` SELECT 에 `M.cDuty, M.cIntro, M.cPhoto` 추가**

- [ ] **Step 4: 검증** — Run: `php -l app/member/MemberModel.php` / Expected: `No syntax errors detected`.
  DB 가 있으면(`docker ps` 에 intranet-db): 빈 DB 와 기존 DB 각각에 `docker exec -i intranet-db mariadb -uroot -p... intranet < sql/schema.sql` 을 **두 번** 실행 → 오류 없음, `SHOW COLUMNS FROM TBL_MEMBER` 에 세 칸이 한 번씩. DB 가 없으면 이 확인을 건너뛰었다고 보고에 적는다.

- [ ] **Step 5: 커밋** — `git commit -m "Hong 회원에 담당 업무·소개·프로필 사진 칸 추가 (기존 DB 는 schema.sql 재실행)"`

---

### Task 3: 직원 디렉터리 화면 + 사진 전달

**Files:**
- Create: `app/directory/ProfilePhoto.php`, `app/directory/DirectoryModel.php`, `app/directory/DirectoryController.php`, `tpl/pc/directory/index.php`
- Modify: `tpl/pc/inc/header.php` (`$aMenuList`), `public/css/intranet.css`, header 의 `intranet.css?v=5` → `?v=6`
- Test: `tests/directory/profile_photo_test.php`

**Interfaces:**
- Consumes: Task 1 `ProfilePolicy::cleanKeyword/initial/deptLabel`, Task 2 칸
- Produces:
  - `ProfilePhoto::DIR` = `__DIR__.'/../../files/profile/'`
  - `ProfilePhoto::path( String $cFile ) : String` — `$cFile` 이 비었거나 `basename($cFile) !== $cFile` 이거나 파일이 없으면 `''`, 있으면 전체 경로
  - `ProfilePhoto::save( Array $aFile ) : Array` — `CommonClass::uploadImage( $aFile, self::DIR, 'profile' )` 결과 그대로
  - `ProfilePhoto::delete( String $cFile ) : void` — `path()` 가 있으면 `unlink`
  - `ProfilePhoto::url( Array $aMember ) : String` — `cPhoto` 비면 `''`, 아니면 `'/directory/photo?nIdx='.nIdx.'&v='.rawurlencode(cPhoto)`
  - `DirectoryModel::getDeptList() : Array` — 사용 중 부서 `nIdx, cName, nMemberCnt`(emUse=Y 회원 수), `nSort, nIdx` 순 (`DeptModel::getList(true)` 재사용 가능하면 그것을 쓴다)
  - `DirectoryModel::getMembers( int $nDeptIdx, String $sKeyword ) : Array` — emUse=Y 회원 `nIdx, cName, cPosition, cPhone, cEmail, cDuty, cIntro, cPhoto, cDeptName, emDeptUse(D.emUse)`; `nDeptIdx > 0` 면 그 부서만; 검색은 `cName/cPosition/cDuty/cPhone/cEmail` LIKE (`addcslashes($s,'%_')` 후 `escapeString`); 정렬 `ORDER BY (D.nIdx IS NULL OR D.emUse='N'), D.nSort, M.cName`
  - 라우트 : `GET /directory` (index), `GET /directory/photo?nIdx=`

- [ ] **Step 1: 실패하는 테스트** — `tests/directory/profile_photo_test.php` (bootstrap 사용). 테스트 안에서 `ProfilePhoto::DIR` 에 `test_photo.png` 를 만들고 끝에 지운다.

```php
t_eq( ProfilePhoto::path(''), '', '빈 파일명' );
t_eq( ProfilePhoto::path('../config/db.php'), '', '경로 이탈 차단' );
t_eq( ProfilePhoto::path('nope.png'), '', '없는 파일' );
t_true( ProfilePhoto::path('test_photo.png') !== '', '있는 파일' );
t_eq( ProfilePhoto::url(['nIdx' => 3, 'cPhoto' => '']), '', '사진 없음 → 빈 주소' );
t_eq( ProfilePhoto::url(['nIdx' => 3, 'cPhoto' => 'profile_a.png']), '/directory/photo?nIdx=3&v=profile_a.png', '사진 주소' );
ProfilePhoto::delete('test_photo.png');
t_eq( ProfilePhoto::path('test_photo.png'), '', '삭제됨' );
```

- [ ] **Step 2: 실패 확인** — `php tests/directory/profile_photo_test.php` → 클래스 없음 오류

- [ ] **Step 3: `ProfilePhoto` 구현 → 통과 확인** — Expected: `결과: 통과 7 / 실패 0`

- [ ] **Step 4: `DirectoryModel` 구현** — 위 Interfaces 그대로. `php -l` 통과.

- [ ] **Step 5: `DirectoryController` 구현** (`App\directory`, `extends BaseController`, 생성자에서 `parent::__construct(); $this->checkLogin();`)
  - `index()` : `nDeptIdx`(intval), `sKeyword`(`cleanKeyword`) 받아 `layout('pc/directory/index', [ 'cPageTitle' => '직원 디렉터리', 'aDeptList', 'aMembers', 'nDeptIdx', 'sKeyword', 'nTotal' ])`. `nTotal` = 사용 중 직원 전체 수("전체 (N)" 표시용)
  - `photo()` : `getMember` → emUse 무관, `ProfilePhoto::path(cPhoto)` 가 `''` 면 `http_response_code(404); exit;`. `getimagesize` 의 mime 으로 `Content-Type`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, max-age=3600`, `readfile`

- [ ] **Step 6: 화면 `tpl/pc/directory/index.php`** — 스펙 4-1·4-2 그대로 (왼쪽 `col-lg-3` 부서 목록 / 오른쪽 `col-lg-9` 검색 폼(GET, `nDeptIdx` hidden 유지) + 카드 `row` 안 `col-xl-3 col-lg-4 col-md-6`).
  - 카드 데이터는 `data-*` 속성(모두 `C::h`)에 넣고, 카드 클릭 시 모달 `#memberModal` 을 jQuery `.text()`/`.attr()` 로 채움. 연락처 `tel:`, 이메일 `mailto:` (값 없으면 `-`)
  - 아바타 : `ProfilePhoto::url()` 있으면 `<img>`, 없으면 `ProfilePolicy::initial()` 을 `--main-color` 배경 원 안에
  - 부서 표시는 `ProfilePolicy::deptLabel($aRow)`
  - 카드·모달 어디에도 메신저 대화하기 버튼을 두지 않는다 (사용자 결정)
  - 모달 대상이 본인(`$member['nIdx']`)일 때만 아래쪽에 `<a href="/mypage">내 정보 수정</a>`
  - 결과 0명 : "조건에 맞는 직원이 없습니다."

- [ ] **Step 7: 메뉴·CSS** — header `$aMenuList` 의 `resource` 앞에 `[ 'directory', '/directory', 'fa-address-book', '직원 디렉터리', false ]`. CSS 에 `.dir-avatar`(원형, 64px / 모달 120px, `object-fit: cover`), `.dir-card`(cursor pointer, 담당 업무 한 줄 말줄임) 추가, `?v=6`.

- [ ] **Step 8: 확인** — `php -l` 로 새 PHP 파일 4개 확인. `sh tests/run.sh` → `실패한 파일 수: 0`. 실행 환경이 있으면 브라우저 확인 : 메뉴 활성, 부서 필터, `%` 검색, 담당 업무에 `<b>x</b>` 넣은 회원이 글자로 보임, 카드 클릭 → 모달, 본인 모달에만 "내 정보 수정", 로그아웃 상태로 `/directory/photo?nIdx=1` → 로그인 화면. 환경이 없으면 건너뛴 항목을 보고에 적는다.

- [ ] **Step 9: 커밋** — `git commit -m "Hong 직원 디렉터리 메뉴 추가 (부서별 목록·검색·상세)"`

---

### Task 4: 내 정보에서 프로필 수정

**Files:**
- Modify: `app/mypage/MypageController.php` (`profileProc` 추가, 상단 주석 라우트 목록)
- Modify: `tpl/pc/mypage/index.php`

**Interfaces:**
- Consumes: `ProfilePolicy::checkProfile`, `ProfilePhoto::save/delete/url`, `MemberModel::updateMember( int, Array ) : bool`
- Produces: `POST /mypage/profileProc` (multipart) — 필드 `cPhone`, `cDuty`, `cIntro`, `cPhoto`(파일), `emPhotoDel`(`Y` 체크박스)

- [ ] **Step 1: `profileProc()` 구현**
  1. `checkPost()`; `$nIdx` = 공유값 `member.nIdx`
  2. 문자열 아니면 `''`, `trim` 후 `checkProfile` → 오류면 `alertMove($cMsg)`
  3. 새 파일(`$_FILES['cPhoto']['error'] != UPLOAD_ERR_NO_FILE`) 있으면 `ProfilePhoto::save` → 실패면 `alertMove(msg)`; 성공 시 `$cNewPhoto`
  4. `updateMember` 로 `cPhone, cDuty, cIntro` (+ 새 사진이면 `cPhoto` = 새 파일, 아니고 `emPhotoDel == 'Y'` 면 `''`). 실패면 새로 올린 파일을 지우고 `alertMove('저장에 실패했습니다.')`
  5. 성공하고 사진이 바뀌었으면 이전 `cPhoto` 를 `ProfilePhoto::delete`
  6. `alertMove('프로필을 저장했습니다.', '/mypage')`

- [ ] **Step 2: 화면** — "내 정보" 표에 담당 업무·한 줄 소개 행 추가. 안내 문구를 `이름·부서·직급·이메일 변경은 관리자에게 요청하세요.` 로. 그 아래(같은 `col-lg-5`) "프로필 수정" 카드 : 현재 사진/이니셜 미리보기, `<input type="file" name="cPhoto" accept="image/png,image/jpeg,image/gif,image/webp">`, 사진 있을 때만 "사진 삭제" 체크, 연락처(`maxlength=20`), 담당 업무·소개(`maxlength=200`), `enctype="multipart/form-data"`, `_token` hidden, 저장 버튼. 임시 비밀번호 상태(`$bForce`)에서는 카드를 숨김.

- [ ] **Step 3: 확인** — `php -l app/mypage/MypageController.php`. 실행 환경이 있으면 : 사진 올리기→디렉터리에 보임→교체 시 이전 파일이 `files/profile/` 에서 사라짐, 사진 삭제, 연락처 `abc` 거절, `.txt` 를 png 로 이름 바꿔 올리면 거절.

- [ ] **Step 4: 커밋** — `git commit -m "Hong 내 정보에서 프로필 사진·담당 업무·소개·연락처 수정"`

---

### Task 5: 관리자 사용자 폼에 담당 업무·소개·사진 삭제

**Files:**
- Modify: `app/admin/AdminController.php` (`memberProc` ~200-300행)
- Modify: `tpl/pc/admin/member_form.php` (기본값 배열 13-14행, 이메일 칸 뒤)

**Interfaces:**
- Consumes: `ProfilePolicy::checkProfile`, `ProfilePhoto::delete/url`

- [ ] **Step 1: `memberProc`** — 입력 키 목록에 `cDuty`, `cIntro` 추가. 기존 연락처 검사 뒤에 `ProfilePolicy::checkProfile( $aIn['cPhone'], $aIn['cDuty'], $aIn['cIntro'] )` 오류면 `alertMove`. `$aParam` 에 두 칸 추가. 수정이고 `emPhotoDel == 'Y'` 면 `$aParam['cPhoto'] = ''`, 저장 성공 뒤 이전 파일 `ProfilePhoto::delete`. 등록(신규)은 사진 관련 처리 없음.

- [ ] **Step 2: 폼** — 기본값 배열에 `'cDuty' => '', 'cIntro' => '', 'cPhoto' => ''`. 이메일 칸 뒤에 담당 업무·한 줄 소개(`col-md-6`, `maxlength=200`). 수정 화면이고 사진이 있으면 미리보기 + "사진 삭제" 체크 + 안내 `사진은 본인이 내 정보에서 올립니다.`

- [ ] **Step 3: 확인** — `php -l app/admin/AdminController.php`, `sh tests/run.sh` → `실패한 파일 수: 0`

- [ ] **Step 4: 커밋** — `git commit -m "Hong 사용자 관리에 담당 업무·소개 입력과 프로필 사진 삭제 추가"`

---

### Task 6: README

**Files:**
- Modify: `README.md` (기능 목록, 업데이트/설치 안내 부분)

- [ ] **Step 1:** 기능 목록에 "직원 디렉터리 : 부서별 직원 검색·프로필 열람" 추가. 기존 서버 업데이트 안내에 "이번 버전은 `sql/schema.sql` 을 다시 실행해야 회원 테이블에 새 칸이 추가됨 (여러 번 실행해도 안전)" 추가. 프로필 사진은 `files/profile/` (Docker 에서는 `data/files` 볼륨)에 저장된다고 적는다.
- [ ] **Step 2: 커밋** — `git commit -m "Hong README 직원 디렉터리 안내 추가"`
