# 자원 예약 + 관리자 전 부서 일정 구현 계획

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 관리자가 회의실·장비를 관리하고 직원이 자원별 주간 달력에서 겹침 없이 예약하는 "자원 예약" 메뉴를 추가한다. 캘린더에서는 관리자가 모든 부서 일정을 보고, 대상 부서를 골라 등록하게 한다.

**Architecture:** 기존 구조 그대로 `app/resource/`(Controller + Model 2개) · `tpl/pc/resource/` · `sql/schema.sql` 에 만든다. 시간·겹침·권한 판정은 DB 없이 배열만 받는 `ResourcePolicy` 에 모아 단위 테스트한다. 동시 예약은 트랜잭션 + 자원 행 `FOR UPDATE` 잠금으로 한 줄로 세운다. 캘린더는 `CalendarModel`·`CalendarController`·템플릿만 고친다.

**Tech Stack:** PHP 7.4 (프레임워크 없음), MariaDB(InnoDB), jQuery + AdminLTE(Bootstrap 4), FullCalendar 6 무료판 (`/plugins/fullcalendar/`, 이미 있음)

**Spec:** `docs/superpowers/specs/2026-12-08-resource-booking-design.md`. 구현 전에 반드시 함께 읽는다. 이 계획은 spec의 화면 설명과 규칙 표를 반복하지 않는다.

## Global Constraints

- PHP 7.4 문법만 쓴다 (`match`, `?->`, named args, union type 금지)
- 코드 주석과 화면 문구는 한국어로 쓴다
- 변수 접두어: `n` 숫자, `c` 문자열, `tx` 텍스트, `em` ENUM, `dt` 일시, `a` 배열, `b` bool, `o` 객체
- 쿼리: 숫자는 `intval()`, 문자열은 `$oDB->escapeString()` 후 넣는다. 조회는 `getRow`/`getAll`, 변경은 `insert`/`update`, 잠금 조회는 `query` 를 쓴다
- 등록·수정·삭제 메서드는 첫 줄에서 `$this->checkPost();` 를 부른다. ajax 응답은 `CommonClass::jsonOut([ 'result' => bool, 'msg' => ... ])`, 관리자 폼 응답은 `CommonClass::alertMove()`
- 화면 출력은 `C::h()` 로 이스케이프한다
- 일시 문자열은 모두 `'Y-m-d H:i:s'` (한국 시간, 시간대 없음). 종료 시각은 포함하지 않는다
- 예약 규칙 값: 최소 **10분**, 최대 **14일**, 이름 1~50자, 설명 200자 이하, 용도 1~100자
- 자원 종류 `ROOM`(회의실) / `EQUIP`(장비). 사용 여부 `emUse` `Y`/`N`. 예약 취소 `emDel` `Y`/`N`
- 커밋 메시지 형식: `Hong <무엇을 왜>` + 빈 줄 + `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`

## Review Focus

1. **동시 예약**: 두 사람이 같은 자원의 같은 칸을 거의 동시에 저장하면 한 명만 성공해야 한다. Task 4의 잠금 순서와 Task 7의 수동 확인 단계(브라우저 두 개)로 확인한다
2. **맞닿은 예약**: 10:00~11:00 다음에 11:00~12:00은 허용하고 10:59~11:30은 거절해야 한다 (Task 2 테스트)
3. **지금 칸 예약**: 10:05에 "지금부터" 10:00~11:00 칸을 드래그하면 막히지 않아야 한다. 시작은 **30분 전까지** 허용한다 *(계획 판단: 30분 칸 하나)* (Task 2 테스트)
4. **진행 중 예약의 드래그**: 진행 중 예약은 시작을 옮길 수 없고 끝만 늘리거나 줄일 수 있다. 서버도 시작 변경을 거절해야 한다 (Task 2 테스트 + Task 6 `startEditable`)
5. **주소 직접 호출**: 일반 직원이 남의 예약 번호로 `/resource/saveProc`·`moveProc`·`cancelProc` 을 부르거나, 사용 중지된 자원 번호로 예약하거나, 캘린더 `saveProc` 에 `nDeptIdx` 를 넣어 다른 부서 일정을 만들면 거절해야 한다 (Task 2·3 테스트 + Task 3·6 구현)

---

## 파일 구조

| 파일 | 책임 |
|---|---|
| `sql/schema.sql` (수정) | `TBL_RESOURCE`, `TBL_RESOURCE_BOOKING` 추가 |
| `README.md` (수정) | 기존 서버에 테이블 추가하는 절차 한 줄 |
| `app/resource/ResourcePolicy.php` (신규) | 시간 규칙·겹침·권한 판정 (DB 없는 static 함수) |
| `app/resource/ResourceModel.php` (신규) | 자원 CRUD, 남은 예약 수, 지금 사용 중인 자원 |
| `app/resource/BookingModel.php` (신규) | 예약 조회, 잠금 저장(등록·수정), 취소 |
| `app/resource/ResourceController.php` (신규) | `/resource` 화면 + ajax |
| `tpl/pc/resource/index.php` (신규) | 예약 화면 |
| `app/func/DateUtil.php` (신규) | `parseIso`, `isDate` (캘린더와 공용) |
| `app/admin/AdminController.php`, `tpl/pc/admin/resource.php` (수정·신규) | 자원 관리 |
| `tpl/pc/inc/header.php` (수정) | "자원 예약" 메뉴, "자원 관리" 관리자 메뉴 |
| `app/calendar/CalendarModel.php`, `CalendarController.php`, `tpl/pc/calendar/index.php` (수정) | 관리자 전 부서 일정 |
| `tests/resource/ResourcePolicyTest.php`, `tests/calendar/CalendarScopeTest.php` (신규) | 단위 테스트 (`tests/task/TaskPolicyTest.php` 와 같은 실행 스크립트 방식) |

### 공통 배열 형태

- **회원** `$aMember`: `$this->viewClass->__getShareDataVal('member')` → `nIdx`, `nDeptIdx`, `emLevel`, `cName`, `cPosition`, `cDeptName`
- **자원** `$aResource`: `TBL_RESOURCE` 행 그대로
- **예약** `$aBooking`: `TBL_RESOURCE_BOOKING` 행 + 조인 값 `cName`(예약자 이름), `cPosition`

---

### Task 1: 테이블 추가

**Files:**
- Modify: `sql/schema.sql` (캘린더 블록 뒤에 `-- 자원 예약` 구획)
- Modify: `README.md` (26행 "업무 기능 추가 이전에…" 아래)

**Interfaces:**
- Produces: spec 3장 컬럼 그대로인 `TBL_RESOURCE`, `TBL_RESOURCE_BOOKING`. 둘 다 `CREATE TABLE IF NOT EXISTS … ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`. 인덱스는 `TBL_RESOURCE`: `KEY idx_use (emUse, emType, nSort)`, `TBL_RESOURCE_BOOKING`: `KEY idx_range (nResourceIdx, emDel, dtStart, dtEnd)`, `KEY idx_nMemberIdx (nMemberIdx)`. `cColor` 기본값은 `'#3b82f6'`, `cDesc` 기본값은 `''`

- [ ] **Step 1: CREATE 문 2개를 `sql/schema.sql` 에 추가한다** (컬럼마다 기존처럼 한국어 COMMENT)
- [ ] **Step 2: README에 한 줄 추가한다**: "자원 예약 추가 이전에 설치한 서버: sql/schema.sql 의 "자원 예약" 구획 CREATE 문 2개를 DB에서 한 번 실행 (테이블을 먼저 만든 뒤 `git pull`)"
- [ ] **Step 3: 로컬 DB에 실행해서 확인한다**

Run: `docker compose exec -T db mysql -u root -p"$MYSQL_ROOT_PASSWORD" <DB명> < sql/schema.sql` (DB명·계정은 `docker-compose.yml` 참고) 후 `SHOW CREATE TABLE TBL_RESOURCE_BOOKING;`
Expected: 오류 없음, 두 테이블 존재

- [ ] **Step 4: 커밋한다**: `Hong 자원 예약용 테이블 추가`

---

### Task 2: ResourcePolicy (시간·겹침·권한 판정)

**Files:**
- Create: `app/resource/ResourcePolicy.php` (namespace `App\resource`, `Class ResourcePolicy`, 모두 `public static`)
- Test: `tests/resource/ResourcePolicyTest.php`

**Interfaces:**
- Produces:
  - 상수 `MIN_MINUTES = 10`, `MAX_DAYS = 14`, `PAST_GRACE_MINUTES = 30`
  - `isOverlap( String $dtAStart, String $dtAEnd, String $dtBStart, String $dtBEnd ) : bool`: `A시작 < B종료 AND A종료 > B시작`
  - `findConflict( Array $aBookings, String $dtStart, String $dtEnd, int $nExceptIdx ) : ?Array`: `emDel = 'Y'` 와 `nIdx == $nExceptIdx` 를 빼고 처음 겹치는 행을 돌려준다
  - `conflictMessage( Array $aBooking ) : String`: `"이미 예약됨: 12/08 10:00~11:00 홍길동 (영업팀 주간회의)"`. 날짜가 다르면 종료에도 `m/d` 를 붙인다: `"12/08 10:00~12/09 18:00"`
  - `stateOf( Array $aBooking, String $dtNow ) : String`: `'BEFORE'` | `'ONGOING'` | `'ENDED'`
  - `canEdit( Array $aBooking, Array $aMember ) : bool`: 취소 안 됨 AND (예약자 본인 OR 관리자). 시간 상태는 보지 않는다
  - `checkNew( String $dtStart, String $dtEnd, String $dtNow ) : String`: 오류 문구를 돌려주고, 통과하면 `''`. 시작 < 지금−30분이면 거절, 길이 < 10분이거나 > 14일이면 거절
  - `checkChange( Array $aOld, String $dtStart, String $dtEnd, String $dtNow ) : String`: ENDED면 거절. ONGOING이면 `$dtStart !== $aOld['dtStart']` 거절, `$dtEnd <= $dtNow` 거절, 길이 규칙 적용. BEFORE면 `checkNew` 와 같다
  - `endNow( String $dtNow ) : String`: 초를 올려 다음 분으로 (`10:05:00` → `10:05:00`, `10:05:01` → `10:06:00`)

- [ ] **Step 1: 실패하는 테스트를 쓴다.** `TaskPolicyTest.php` 의 `check()` 방식을 그대로 쓰고, 끝에 `"{$nTotal}건 중 실패 {$nFail}건"` 을 출력한 뒤 실패가 있으면 `exit(1)` 한다. 들어갈 검사는 다음과 같다 (`$dtNow = '2026-12-08 10:05:00'`).

```php
// 겹침
check('맞닿음 허용',  !ResourcePolicy::isOverlap('2026-12-08 10:00:00','2026-12-08 11:00:00','2026-12-08 11:00:00','2026-12-08 12:00:00'));
check('걸침 거절',     ResourcePolicy::isOverlap('2026-12-08 10:00:00','2026-12-08 11:00:00','2026-12-08 10:59:00','2026-12-08 11:30:00'));
check('포함 거절',     ResourcePolicy::isOverlap('2026-12-08 09:00:00','2026-12-08 12:00:00','2026-12-08 10:00:00','2026-12-08 10:30:00'));
// findConflict : 취소된 것·자기 자신 무시, 겹치면 그 행
$aList = [ ['nIdx'=>1,'emDel'=>'Y','dtStart'=>'2026-12-08 10:00:00','dtEnd'=>'2026-12-08 11:00:00'],
           ['nIdx'=>2,'emDel'=>'N','dtStart'=>'2026-12-08 10:00:00','dtEnd'=>'2026-12-08 11:00:00'] ];
check('취소 무시·겹침 찾음', ResourcePolicy::findConflict($aList,'2026-12-08 10:30:00','2026-12-08 11:30:00',0)['nIdx'] === 2);
check('자기 자신 제외',      ResourcePolicy::findConflict($aList,'2026-12-08 10:30:00','2026-12-08 11:30:00',2) === null);
// 문구
check('겹침 문구', ResourcePolicy::conflictMessage(['dtStart'=>'2026-12-08 10:00:00','dtEnd'=>'2026-12-08 11:00:00','cName'=>'홍길동','cTitle'=>'영업팀 주간회의'])
                   === '이미 예약됨: 12/08 10:00~11:00 홍길동 (영업팀 주간회의)');
// 새 예약
check('30분 전 시작 허용', ResourcePolicy::checkNew('2026-12-08 09:35:00','2026-12-08 11:00:00',$dtNow) === '');
check('31분 전 시작 거절', ResourcePolicy::checkNew('2026-12-08 09:34:00','2026-12-08 11:00:00',$dtNow) !== '');
check('10분 허용',         ResourcePolicy::checkNew('2026-12-08 11:00:00','2026-12-08 11:10:00',$dtNow) === '');
check('9분 거절',          ResourcePolicy::checkNew('2026-12-08 11:00:00','2026-12-08 11:09:00',$dtNow) !== '');
check('14일 허용',         ResourcePolicy::checkNew('2026-12-09 00:00:00','2026-12-23 00:00:00',$dtNow) === '');
check('14일 초과 거절',    ResourcePolicy::checkNew('2026-12-09 00:00:00','2026-12-23 00:01:00',$dtNow) !== '');
check('종료가 시작 이전 거절', ResourcePolicy::checkNew('2026-12-08 12:00:00','2026-12-08 11:00:00',$dtNow) !== '');
// 상태별 변경
$aOngoing = ['dtStart'=>'2026-12-08 10:00:00','dtEnd'=>'2026-12-08 11:00:00'];
check('진행 중 상태',       ResourcePolicy::stateOf($aOngoing,$dtNow) === 'ONGOING');
check('진행 중 연장 허용',   ResourcePolicy::checkChange($aOngoing,'2026-12-08 10:00:00','2026-12-08 12:00:00',$dtNow) === '');
check('진행 중 시작 변경 거절', ResourcePolicy::checkChange($aOngoing,'2026-12-08 10:30:00','2026-12-08 12:00:00',$dtNow) !== '');
check('진행 중 종료를 과거로 거절', ResourcePolicy::checkChange($aOngoing,'2026-12-08 10:00:00','2026-12-08 10:05:00',$dtNow) !== '');
$aEnded = ['dtStart'=>'2026-12-08 08:00:00','dtEnd'=>'2026-12-08 09:00:00'];
check('끝난 예약 거절',      ResourcePolicy::checkChange($aEnded,'2026-12-08 08:00:00','2026-12-08 09:30:00',$dtNow) !== '');
check('시작 전 과거로 이동 거절', ResourcePolicy::checkChange(['dtStart'=>'2026-12-08 13:00:00','dtEnd'=>'2026-12-08 14:00:00'],'2026-12-08 08:00:00','2026-12-08 09:00:00',$dtNow) !== '');
check('정각은 끝남',          ResourcePolicy::stateOf(['dtStart'=>'2026-12-08 09:00:00','dtEnd'=>'2026-12-08 10:05:00'],$dtNow) === 'ENDED');
// 지금 종료
check('지금 종료 올림', ResourcePolicy::endNow('2026-12-08 10:05:01') === '2026-12-08 10:06:00');
check('지금 종료 정각', ResourcePolicy::endNow('2026-12-08 10:05:00') === '2026-12-08 10:05:00');
// 권한
$aB = ['nMemberIdx'=>1,'emDel'=>'N'];
check('본인 수정',   ResourcePolicy::canEdit($aB,['nIdx'=>1,'emLevel'=>'USER']));
check('남 수정 불가', !ResourcePolicy::canEdit($aB,['nIdx'=>2,'emLevel'=>'USER']));
check('관리자 수정',  ResourcePolicy::canEdit($aB,['nIdx'=>9,'emLevel'=>'ADMIN']));
check('취소된 건 불가', !ResourcePolicy::canEdit(['nMemberIdx'=>1,'emDel'=>'Y'],['nIdx'=>1,'emLevel'=>'USER']));
```

- [ ] **Step 2: 실행해서 실패를 확인한다**

Run: `php tests/resource/ResourcePolicyTest.php`
Expected: `Class "App\resource\ResourcePolicy" not found` 오류

- [ ] **Step 3: `ResourcePolicy` 를 구현한다.** 일시 비교는 `strtotime()` 으로 한다. 같은 형식이라 문자열 비교도 되지만, 길이 계산과 섞이지 않게 한 가지로 통일한다. 오류 문구 예: `'시작은 지금보다 앞설 수 없습니다.'`, `'예약은 최소 10분입니다.'`, `'예약은 최대 14일입니다.'`, `'종료가 시작보다 뒤여야 합니다.'`, `'이미 끝난 예약은 바꿀 수 없습니다.'`, `'사용 중인 예약은 시작 시간을 바꿀 수 없습니다.'`, `'종료는 지금보다 뒤여야 합니다.'`
- [ ] **Step 4: 실행해서 통과를 확인한다**

Run: `php tests/resource/ResourcePolicyTest.php`
Expected: `… 실패 0건`, 종료 코드 0

- [ ] **Step 5: 커밋한다**: `Hong 자원 예약 시간·겹침·권한 판정 로직과 테스트 추가`

---

### Task 3: 캘린더 관리자 전 부서 일정

**Files:**
- Create: `app/func/DateUtil.php`
- Modify: `app/calendar/CalendarModel.php` (`getRange`, `canView`)
- Modify: `app/calendar/CalendarController.php` (`index`, `events`, `saveProc`, `parseDate`/`isDate` 위임)
- Modify: `tpl/pc/calendar/index.php` (대상 부서 선택 칸)
- Test: `tests/calendar/CalendarScopeTest.php`

**Interfaces:**
- Produces:
  - `App\func\DateUtil::isDate( String $cDate ) : bool`, `DateUtil::parseIso( String $cIso ) : String`: `CalendarController` 의 `isDate`/`parseDate` 본문을 그대로 옮긴다. 컨트롤러의 두 메서드는 한 줄로 위임만 한다
  - `CalendarModel::canView` 변경: `DEPT` 이고 관리자면 `true`. `PERSONAL` 은 그대로 본인만
  - `CalendarModel::getRange` 변경: 관리자면 DEPT 조건이 `(C.emScope = 'DEPT')`. 결과에 `LEFT JOIN TBL_DEPT D ON D.nIdx = C.nDeptIdx` 로 `D.cName As cDeptName` 를 추가한다
  - `events` JSON: 관리자이고 `emScope == 'DEPT'` 이면 `title` 을 `'['.$cDeptName.'] '.$cTitle` 로 만든다 (`cDeptName` 이 비면 `[부서 없음]`). `extendedProps` 에 `deptIdx`(int)와 `rawTitle`(원래 제목)을 추가한다
  - `saveProc` 입력 `nDeptIdx`: 관리자이고 `emScope == 'DEPT'` 일 때만 읽고, `DeptModel::isUseDept()` 가 거짓이면 `'부서를 확인해 주세요.'` 로 거절한다. 일반 직원이 보낸 값은 무시하고 기존 규칙을 따른다
  - `index` 뷰 변수 `aDeptList`: 관리자면 `(new DeptModel())->getList(true)`, 아니면 `[]`

- [ ] **Step 1: 실패하는 테스트를 쓴다.** `CalendarModel` 의 생성자는 DB에 연결하지 않으므로 `canView`/`canEdit` 를 바로 부른다.

```php
$o      = new CalendarModel();
$aKim   = ['nIdx'=>1,'nDeptIdx'=>10,'emLevel'=>'USER'];
$aPark  = ['nIdx'=>3,'nDeptIdx'=>20,'emLevel'=>'USER'];
$aAdmin = ['nIdx'=>9,'nDeptIdx'=>30,'emLevel'=>'ADMIN'];
$aDept10     = ['emScope'=>'DEPT','nDeptIdx'=>10,'nMemberIdx'=>1];
$aPersonKim  = ['emScope'=>'PERSONAL','nDeptIdx'=>0,'nMemberIdx'=>1];
check('관리자 다른 부서 일정 보기',  $o->canView($aDept10,$aAdmin));
check('관리자 다른 부서 일정 수정',  $o->canEdit($aDept10,$aAdmin));
check('관리자도 남의 개인 일정 못 봄', !$o->canView($aPersonKim,$aAdmin));
check('같은 부서원 보기',           $o->canView($aDept10,$aKim));
check('다른 부서원 못 봄',          !$o->canView($aDept10,$aPark));
```

- [ ] **Step 2: 실행해서 실패를 확인한다**

Run: `php tests/calendar/CalendarScopeTest.php`
Expected: `FAIL : 관리자 다른 부서 일정 보기`, `FAIL : 관리자 다른 부서 일정 수정`

- [ ] **Step 3: `DateUtil` 를 만들고, `CalendarModel`·`CalendarController` 를 위 Interfaces대로 고친다**
- [ ] **Step 4: 템플릿을 고친다.** 관리자면 공개 범위 옆에 `<select name="nDeptIdx" id="nDeptIdx">` (aDeptList)를 두고, `emScope == 'DEPT'` 일 때만 보이고 활성화한다. 새 일정은 `member.nDeptIdx` 로, 기존 일정은 `p.deptIdx` 로 채운다. 관리자 화면에서 기존 일정의 제목 칸에는 `p.rawTitle` 을 넣어 `[부서명]` 이 제목에 저장되지 않게 한다. 부서 option 문구에서 내 부서명이 고정 표기된 `부서 (<?= cDeptName ?>)` 는 관리자에게는 `부서` 로만 보인다
- [ ] **Step 5: 테스트와 문법을 확인한다**

Run: `php tests/calendar/CalendarScopeTest.php && php tests/task/TaskPolicyTest.php && php -l app/calendar/CalendarController.php && php -l app/calendar/CalendarModel.php && php -l app/func/DateUtil.php`
Expected: 실패 0건, `No syntax errors detected` 3회

- [ ] **Step 6: 브라우저로 확인한다.** 관리자로 로그인해서 다른 부서 일정이 `[부서명]` 과 함께 보이는지, 대상 부서를 바꿔 등록하면 그 부서원 계정에서 보이는지, 수정해도 제목에 `[부서명]` 이 붙지 않는지 본다. 일반 직원 화면은 바뀌지 않아야 한다
- [ ] **Step 7: 커밋한다**: `Hong 관리자가 캘린더에서 모든 부서 일정을 보고 대상 부서를 골라 등록하도록 수정`

---

### Task 4: 자원·예약 모델

**Files:**
- Create: `app/resource/ResourceModel.php`, `app/resource/BookingModel.php` (둘 다 `extends App\Model`, 생성자는 비워 둔다: `CalendarModel` 과 같다)

**Interfaces:**
- Consumes: `ResourcePolicy::findConflict`, `conflictMessage` (Task 2)
- Produces:
  - `ResourceModel::$aTypeName = [ 'ROOM' => '회의실', 'EQUIP' => '장비' ]`
  - `ResourceModel::getList( bool $bUseOnly = false ) : Array`: 정렬 `emUse='N'`, `emType`(ROOM 먼저), `nSort`, `nIdx`
  - `getResource( int $nIdx )`: 행 또는 `''` (기존 모델 관례)
  - `existName( String $cName, int $nExceptIdx ) : bool`: 사용 중(`emUse='Y'`)인 자원끼리만 비교한다
  - `insertResource( Array $aParam ) : int`, `updateResource( int $nIdx, Array $aParam ) : bool`
  - `countRemainBooking( int $nIdx, String $dtNow ) : int`: `emDel='N' AND dtEnd > $dtNow`
  - `getInUseIdx( String $dtNow ) : Array`: 지금 예약이 걸린 자원 번호 목록 (`dtStart <= now < dtEnd`)
  - `BookingModel::getRange( int $nResourceIdx, String $dtFrom, String $dtTo ) : Array`: 취소 안 된 예약 + `M.cName, M.cPosition` (`LIMIT 2000`)
  - `getBooking( int $nIdx )`: 행(+예약자 이름) 또는 `''`. 취소된 것도 돌려준다 (판정은 `ResourcePolicy::canEdit`)
  - `saveLocked( int $nIdx, Array $aParam ) : Array`: 반환은 `[ 'result' => bool, 'msg' => String, 'nIdx' => int ]`. `$nIdx == 0` 이면 등록(`$aParam` 에 `nResourceIdx, nMemberIdx, cTitle, dtStart, dtEnd`), 0보다 크면 수정(`cTitle, dtStart, dtEnd` 만). 순서는 아래와 같다

```
transBegin
query("SELECT nIdx, emUse FROM TBL_RESOURCE WHERE nIdx = {자원} FOR UPDATE")   ← 같은 자원 요청을 한 줄로 세움
  자원이 없거나 emUse='N' 이면 → rollback, '사용할 수 없는 자원입니다.'
겹침 후보 조회 : 같은 자원, emDel='N', dtStart < 새 종료 AND dtEnd > 새 시작 (+ 예약자 이름 조인)
ResourcePolicy::findConflict(후보, 새 시작, 새 종료, $nIdx) 가 있으면 → rollback, conflictMessage
insert 또는 update(dtUpdate 갱신) 실패 → rollback, '저장에 실패했습니다.'
transCommit
```
  수정일 때 자원 번호는 기존 예약 행에서 읽는다 (입력으로 받지 않는다). 예외가 나면 반드시 rollback 한다 (`try/finally` 로 `transEnd` 보장)
  - `cancel( int $nIdx ) : bool`: `emDel='Y'`, `dtUpdate` 갱신
  - `endNow( int $nIdx, String $dtEnd ) : bool`: 종료만 당긴다 (앞당기는 것이라 겹침 검사가 필요 없다)

- [ ] **Step 1: 두 모델을 위 Interfaces대로 구현한다**
- [ ] **Step 2: 문법을 확인한다**

Run: `php -l app/resource/ResourceModel.php && php -l app/resource/BookingModel.php`
Expected: `No syntax errors detected` 2회

- [ ] **Step 3: 커밋한다**: `Hong 자원·예약 모델 추가 (자원 행 잠금으로 동시 예약 겹침 방지)`

(DB가 필요한 메서드는 Task 5·6의 브라우저 확인과 Task 7에서 검증한다)

---

### Task 5: 관리자 자원 관리

**Files:**
- Modify: `app/admin/AdminController.php` (상단 주소 주석, 생성자에 `ResourceModel`, 메서드 2개)
- Create: `tpl/pc/admin/resource.php` (`tpl/pc/admin/dept.php` 의 목록 + 등록·수정 폼 배치를 따른다)
- Modify: `tpl/pc/inc/header.php` (`$aAdminMenu` 에 `[ 'resource', '/admin/resource', 'fa-door-open', '자원 관리' ]` 를 부서 관리 다음에)

**Interfaces:**
- Consumes: `ResourceModel` 전체 (Task 4)
- Produces: `AdminController::resource()` (뷰 변수 `aResourceList`, `aTypeName`), `AdminController::resourceProc()`
  - 입력: `nIdx, emType, cName, cDesc, cColor, nSort, emUse`
  - 검증: 종류 ∈ `$aTypeName`, 이름 1~50자 + `existName`, 설명 ≤ 200자, 색 `/^#[0-9a-fA-F]{6}$/`
  - 사용 중지(Y→N)할 때 `countRemainBooking > 0` 이면 `"남은 예약 {N}건이 있어 사용 중지할 수 없습니다. 자원 예약 화면에서 먼저 취소해 주세요."` 를 띄운다
  - 다시 사용(N→Y)으로 바꿀 때도 `existName` 으로 이름 중복을 확인한다
  - 결과는 `alertMove( '저장되었습니다.', '/admin/resource' )`

- [ ] **Step 1: 컨트롤러, 템플릿, 메뉴를 구현한다.** 목록 칸은 종류 · 이름(색 점) · 설명 · 정렬 · 사용 여부 · 수정 버튼이다. 색 선택지는 캘린더 `$aColorList` 에서 '기본'을 뺀 7색으로 한다
- [ ] **Step 2: 문법을 확인한다**: `php -l app/admin/AdminController.php && php -l tpl/pc/admin/resource.php`
- [ ] **Step 3: 브라우저로 확인한다.** 회의실 2개와 장비 1개를 등록하고, 같은 이름이면 거절되는지, 수정과 사용 중지·재사용이 되는지, 일반 직원이 `/admin/resource` 에 들어가면 막히는지 본다
- [ ] **Step 4: 커밋한다**: `Hong 관리자가 회의실·공용 장비를 추가·수정·사용 중지할 수 있도록 자원 관리 추가`

---

### Task 6: 자원 예약 화면과 ajax

**Files:**
- Create: `app/resource/ResourceController.php`, `tpl/pc/resource/index.php`
- Modify: `tpl/pc/inc/header.php` (`$aMenuList` 의 캘린더 다음에 `[ 'resource', '/resource', 'fa-door-open', '자원 예약', false ]`)

**Interfaces:**
- Consumes: `ResourcePolicy` (Task 2), `DateUtil` (Task 3), `ResourceModel`, `BookingModel` (Task 4)
- Produces (주소는 spec 4-3 표):
  - 생성자: `checkLogin()`, 모델 2개, `$this->aMember`
  - `index()`: 뷰 변수 `aResourceList`(사용 중만), `aTypeName`, `aInUseIdx`, `bIsAdmin`, `aPageJs` (캘린더와 같은 FullCalendar 2개)
  - `events()`: GET `nResourceIdx, start, end`. 범위 검증은 캘린더 `events()` 와 같다 (최대 400일). 항목마다 다음을 넣는다

```
id, title(cTitle), start, end ('Y-m-d\TH:i:s'), backgroundColor/borderColor = 자원 cColor,
classNames = 내 예약이면 ['bk-mine'],
editable          = canEdit && state != 'ENDED',
startEditable     = canEdit && state == 'BEFORE',
durationEditable  = canEdit && state != 'ENDED',
extendedProps     = { author: "이름 직급", canEdit, state, mine }
```
  - `saveProc()`: POST `nIdx, nResourceIdx(등록 때만), cTitle, cStartDate, cStartTime, cEndDate, cEndTime`. 시간은 `HH:MM` 이고 종일은 없다. 순서는 입력 검증 → (수정이면) `getBooking` + `canEdit` → `checkNew`/`checkChange` → `saveLocked`
  - `moveProc()`: POST `nIdx, start, end` (ISO). `getBooking` + `canEdit` → `checkChange` → `saveLocked( $nIdx, [ cTitle 그대로, dtStart, dtEnd ] )`
  - `cancelProc()`: POST `nIdx`. 상태가 `BEFORE` 면 `cancel`, `ONGOING` 이면 `endNow( $nIdx, ResourcePolicy::endNow(지금) )`, `ENDED` 면 거절한다. 응답에 `'mode' => 'cancel'|'end'` 를 넣는다
  - 판정에 쓰는 "지금"은 요청마다 `date('Y-m-d H:i:s')` 를 한 번 구해서 넘긴다
  - 남의 예약이거나, 없거나, 취소된 예약 → `'없는 예약이거나 수정 권한이 없습니다.'`

- [ ] **Step 1: 컨트롤러를 구현한다**
- [ ] **Step 2: 템플릿을 구현한다** (spec 4-3 스케치와 규칙. 아래는 정해진 값만 적는다)
  - 탭: `ROOM`, `EQUIP` 순서로 묶고 `aInUseIdx` 에 있으면 "사용 중" 점을 붙인다. 고른 탭은 `localStorage['resourceTab']` 에 저장하고, 저장된 자원이 목록에 없으면 첫 번째 탭을 연다. 탭을 바꾸면 `refetchEvents`
  - 자원이 없으면 달력 대신 안내 문구를 보여주고, 관리자에게는 `/admin/resource` 링크도 보여준다. 탭 아래에 고른 자원의 `cDesc` 를 표시한다
  - FullCalendar 옵션: `initialView: 'timeGridWeek'`, `headerToolbar.right: 'timeGridWeek,timeGridDay'`, `allDaySlot: false`, `slotDuration: '00:30:00'`, `scrollTime: '08:00:00'`, `selectable: true`, `selectOverlap: false`, `eventOverlap: false`, `nowIndicator: true`, `selectAllow: 선택 시작 >= 지금−30분`. 화면 쪽 막음은 편의일 뿐이고 판정은 서버가 한다
  - 이벤트 불러오기, 날짜 도우미(`ymd/hm/toLocalIso`), 저장 실패 시 `info.revert()` 는 `tpl/pc/calendar/index.php` 방식을 그대로 쓴다
  - 모달: 용도, 시작 날짜·시간, 종료 날짜·시간 (`step="600"`). 등록·수정 아래에 `등록 : 이름 직급` 을 표시한다. `state == 'ONGOING'` 이면 시작 칸을 비활성화하고 삭제 버튼 문구를 `지금 종료` 로 바꾼다. 남의 예약이나 끝난 예약은 읽기 전용이다
  - 내 예약은 `.bk-mine` 으로 테두리를 굵게 강조한다 (캘린더와 같은 인라인 `<style>` 또는 `intranet.css`)
- [ ] **Step 3: 문법을 확인한다**: `php -l app/resource/ResourceController.php && php -l tpl/pc/resource/index.php`
- [ ] **Step 4: 브라우저로 확인한다.** 드래그로 예약하기, 겹치는 칸에 드래그하면 막히는지, 폼에서 겹치는 시간을 입력하면 서버 문구가 나오는지, 내 예약 이동·늘리기, 진행 중 예약은 끝만 늘어나는지, "지금 종료", 다른 계정에서 남의 예약이 읽기 전용인지, 관리자는 남의 예약을 취소할 수 있는지 본다
- [ ] **Step 5: 커밋한다**: `Hong 회의실·장비를 주간 달력에서 겹침 없이 예약하는 자원 예약 화면 추가`

---

### Task 7: 전체 확인

**Files:** 없음 (문제가 나오면 해당 Task 파일을 고친다)

- [ ] **Step 1: 테스트 전체와 문법 검사를 돌린다**

Run: `for f in tests/*/*Test.php; do php "$f" || exit 1; done; for f in app/resource/*.php app/calendar/*.php app/admin/AdminController.php app/func/DateUtil.php tpl/pc/resource/*.php tpl/pc/admin/resource.php tpl/pc/calendar/index.php tpl/pc/inc/header.php; do php -l "$f" | grep -v "^No syntax" ; done`
Expected: 모든 테스트 실패 0건, 문법 오류 출력 없음

- [ ] **Step 2: 동시 예약을 확인한다.** 두 계정(브라우저 두 개, 하나는 시크릿 창)으로 같은 자원의 같은 칸 예약 창을 띄운 뒤 거의 동시에 저장한다. 한쪽만 성공하고 다른 쪽에는 "이미 예약됨: …" 이 나와야 한다. 그다음 DB에서 `SELECT COUNT(*) FROM TBL_RESOURCE_BOOKING WHERE emDel='N' AND nResourceIdx=? AND dtStart < ? AND dtEnd > ?` 가 1인지 확인한다
- [ ] **Step 3: 사용 중지 흐름을 확인한다.** 앞으로 예약이 있는 자원을 사용 중지하면 막히고, 예약을 취소한 뒤에는 중지되며, 예약 화면 탭에서 사라지는지 본다
- [ ] **Step 4: 남은 수정이 있으면 커밋한다**: `Hong 자원 예약 최종 점검 반영`
