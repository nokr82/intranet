# 업무 관리 (할 일 목록 + 이슈 트래킹) 구현 계획

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 인트라넷에 "업무" 메뉴(내 할 일 · 프로젝트 칸반 · 부서 현황)와 대시보드 "최근 완료된 업무" 카드, 완료 메신저 알림, 첨부를 추가한다.

**Architecture:** 기존 구조 그대로 `app/task/` (Controller + Model) · `tpl/pc/task/` · `sql/schema.sql`. 개인 할 일과 프로젝트 이슈는 `TBL_TASK` 한 테이블. 권한·상태 판정은 DB 없이 배열만 받는 `TaskPolicy` 로 모아 단위 테스트하고, 나머지(쿼리·화면)는 `php -l` + 브라우저 확인.

**Tech Stack:** PHP 7.4+ (프레임워크 없음), MariaDB, jQuery + AdminLTE(Bootstrap 4), SortableJS(새로 추가)

**Spec:** `docs/superpowers/specs/2026-12-04-task-management-design.md` — 구현 전 반드시 함께 읽을 것. 이 계획은 화면 문구·배치를 반복하지 않는다.

## Global Constraints

- PHP 7.4 문법 (`composer.json` platform 7.4) — `match`, nullsafe(`?->`), named args, union type 금지
- 코드 주석·화면 문구는 한국어
- 표기 규칙 : `n` 숫자, `c` 문자열, `tx` 텍스트, `em` ENUM, `dt` 일시, `d` 날짜, `a` 배열, `b` bool, `o` 객체
- 쿼리 : 숫자는 `intval()`, 문자열은 `$oDB->escapeString()` 후 넣기 (기존 모델과 동일). 조회는 `getRow` / `getAll`, 변경은 `insert` / `update`
- 등록·수정·삭제 메서드 첫 줄 `$this->checkPost();` (POST + CSRF), 응답은 `CommonClass::jsonOut([ 'result' => bool, 'msg' => ... ])`
- 화면 출력은 `C::h()` 이스케이프, 업무 내용·댓글은 일반 텍스트
- 상태 `TODO` / `DOING` / `HOLD` / `DONE`, 우선순위 `HIGH` / `NORMAL` / `LOW`
- 지연 = `dDue < 오늘` AND 상태 `TODO`·`DOING` (보류·완료 제외, 마감일 없으면 아님)
- "나만 보기" 개인 할 일(`nProjectIdx = 0 AND emShare = 'N'`)은 본인 외 누구에게도(관리자 포함) 어떤 화면·집계에도 나오지 않음
- 첨부 제한은 `app/variables/site.php` 의 `nFileMaxSize` · `nFileMaxCnt` · `aFileDenyExt`, 저장 `files/task/YYYYMM/32자리hex.dat`
- 완료 알림은 메신저 `TEXT` 메시지, 보낸 사람 = 완료 처리한 사람 (`SYSTEM` 은 안 읽은 수에서 빠지므로 쓰지 않음)
- 커밋 메시지 형식 : `Hong <무엇을 왜>` (기존 커밋과 동일), 사용자가 커밋을 요청한 경우에만 커밋

## Review Focus

1. **주소 직접 호출로 권한 우회** — 다른 부서 직원이 `/task/get`, `/task/download`, `/task/moveProc`, `/task/fileUpload` 에 다른 부서 프로젝트 업무 번호를 넣으면 거부되어야 함 (Task 2 테스트 + Task 4·5·7 확인 단계)
2. **완료 알림 중복** — 체크박스 연타, 두 사람이 동시에 완료 칸으로 드래그, 이미 완료인 업무 재저장 시 알림은 0~1회 (Task 3 `changeStatus` 반환값 + Task 6 확인)
3. **"나만 보기" 누출** — 관리자 대시보드 "전체", 부서 현황 사람별 목록, 프로젝트 진행률에 나만 보기 할 일이 섞이지 않아야 함 (Task 2 테스트 + Task 8·9 확인)
4. **지연 경계값** — 마감일 = 오늘은 지연 아님, 보류는 지연 아님, 마감일 없음은 지연 아님 (Task 2 테스트)
5. **퇴사자·부서 없는 직원** — `emUse = 'N'` 인 사람은 담당자·알림 후보에서 빠지고 알림도 건너뜀, `nDeptIdx = 0` 직원은 부서 현황 "부서 없음"에 묶이지 않고 내 부서 기본값이 비어 있어도 화면이 깨지지 않음 (Task 2 테스트 + Task 4·6·8 확인)

---

## 파일 구조

| 파일 | 책임 |
|---|---|
| `sql/schema.sql` (수정) | 테이블 5개 추가 |
| `app/task/TaskPolicy.php` (신규) | 권한·지연 판정. **DB 없이 배열만** 받는 static 함수 |
| `app/task/ProjectModel.php` (신규) | 프로젝트 CRUD·목록·진행률 |
| `app/task/TaskModel.php` (신규) | 업무 CRUD·목록·상태 변경·현황 집계·최근 완료 |
| `app/task/TaskCommentModel.php` (신규) | 댓글 |
| `app/task/TaskFileModel.php` (신규) | 첨부 메타 |
| `app/task/TaskNotifier.php` (신규) | 완료 알림 발송 (ChatModel 사용) |
| `app/task/TaskController.php` (신규) | 화면 + ajax |
| `tpl/pc/task/index.php` · `project.php` · `board.php` · `dept.php` · `inc/tabs.php` · `inc/modal.php` (신규) | 화면 |
| `public/js/task.js` (신규) | 모달·댓글·첨부 공통 JS (내 할 일·칸반이 같이 씀) |
| `public/plugins/sortablejs/Sortable.min.js` (신규) | 칸반 드래그 |
| `tpl/pc/inc/header.php` (수정) | 메뉴 + 배지 |
| `app/IndexController.php`, `tpl/pc/index.php` (수정) | 대시보드 카드 |
| `tests/task/TaskPolicyTest.php` (신규) | `TaskPolicy` 테스트 (의존성 없는 단순 실행 스크립트) |
| `README.md` (수정) | 운영 서버 테이블 추가 절차 |

### 공통 배열 형태 (모든 Task 가 이 키 이름을 씀)

- **회원** `$aMember` : 컨트롤러의 `$this->viewClass->__getShareDataVal('member')` → `nIdx`, `nDeptIdx`, `emLevel`, `cName`
- **프로젝트** `$aProject` : `TBL_PROJECT` 행 그대로 (`nIdx`, `nMemberIdx`, `emScope`, `nDeptIdx`, `cName`, `txDesc`, `emClose`, `emDel`, …)
- **업무** `$aTask` : `TBL_TASK` 행 + 조인 값
  - `cAssignName`, `nAssignDeptIdx`(담당자 현재 부서, 미지정이면 0), `cAssignDeptName`
  - `cProjectName`, `emProjectScope`, `nProjectDeptIdx`, `emProjectDel` (개인 할 일이면 `''`, `''`, 0, `'N'`)
  - `nFileCnt` (목록 쿼리에서 첨부 수)
- 프로젝트 업무의 권한 판정용 프로젝트 배열은 업무 배열의 조인 값으로 만든다 : `TaskPolicy::projectOf( $aTask )`

---

### Task 1: 테이블 추가

**Files:**
- Modify: `sql/schema.sql` (캘린더 블록 뒤, 메신저 블록 앞에 "업무" 구획 추가)
- Modify: `README.md` (업데이트 표 아래 한 줄)

**Interfaces:**
- Produces: `TBL_PROJECT`, `TBL_TASK`, `TBL_TASK_NOTIFY`, `TBL_TASK_COMMENT`, `TBL_TASK_FILE` — 컬럼·인덱스는 spec 4장 SQL 그대로, `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` 를 각 테이블에 붙임

- [ ] **Step 1: spec 4장의 CREATE 문 5개를 `sql/schema.sql` 에 추가** (구획 주석 `-- 업무` 형식은 기존과 동일)
- [ ] **Step 2: README "업데이트" 표 아래에 추가**
  `- 업무 기능 추가 이전에 설치한 서버 : sql/schema.sql 의 "업무" 구획(TBL_PROJECT ~ TBL_TASK_FILE) CREATE 문만 DB 에서 한 번 실행`
- [ ] **Step 3: 로컬 DB 에 업무 구획만 실행 후 확인**
  Run (Workbench 또는 mysql) : `SHOW TABLES LIKE 'TBL_%TASK%'; SHOW TABLES LIKE 'TBL_PROJECT';`
  Expected : `TBL_TASK`, `TBL_TASK_COMMENT`, `TBL_TASK_FILE`, `TBL_TASK_NOTIFY`, `TBL_PROJECT`
- [ ] **Step 4: 같은 구획을 한 번 더 실행** → 오류 없음 (`IF NOT EXISTS`)
- [ ] **Step 5: 커밋** `Hong 업무 관리 기능용 테이블 추가`

---

### Task 2: 권한·지연 판정 (`TaskPolicy`)

**Files:**
- Create: `app/task/TaskPolicy.php` (namespace `App\task`, `Class TaskPolicy`, 모두 `public static`)
- Create: `tests/task/TaskPolicyTest.php`

**Interfaces:**
- Produces (모든 함수 `Array $aMember` 는 위 회원 형태):
  - `projectOf( Array $aTask ) : ?Array` — 개인 할 일이면 `null`, 아니면 `[ 'nIdx', 'emScope' => emProjectScope, 'nDeptIdx' => nProjectDeptIdx, 'emDel' => emProjectDel ]`
  - `canViewProject( Array $aProject, Array $aMember ) : bool` — 삭제면 false. 관리자 true. `COMPANY` true. `DEPT` 는 `nDeptIdx` 같을 때
  - `canEditProject( Array $aProject, Array $aMember ) : bool` — 업무 등록·드래그 가능 = `canViewProject` 와 같은 규칙
  - `canManageProject( Array $aProject, Array $aMember ) : bool` — 이름·설명 수정, 종료, 삭제 = 만든 사람 또는 관리자 (삭제된 건 false)
  - `isPrivate( Array $aTask ) : bool` — `nProjectIdx == 0 && emShare == 'N'`
  - `canSummary( Array $aTask ) : bool` — 삭제 아님 + 나만 보기 아님 + (프로젝트 업무면 프로젝트 삭제 아님). 회원 무관 (전 직원 요약 공개)
  - `canView( Array $aTask, Array $aMember ) : bool`
    - 삭제면 false
    - 개인 : 본인(`nMemberIdx`) 이면 true / 부서 공개면 `nAssignDeptIdx == 내 부서` 또는 관리자
    - 프로젝트 : `canViewProject( projectOf )`
  - `canEdit( Array $aTask, Array $aMember ) : bool` — 내용 수정 = `canView` + (작성자 · 담당자 · 관리자)
  - `canMove( Array $aTask, Array $aMember ) : bool` — 상태 변경 = 개인 : 본인만 / 프로젝트 : `canEditProject`
  - `canAttach( Array $aTask, Array $aMember ) : bool` — 첨부 올리기 = `canEdit || canMove`
  - `canDelete( Array $aTask, Array $aMember ) : bool` — `canView` + (작성자 · 관리자)
  - `canDeleteFile( Array $aTask, Array $aFile, Array $aMember ) : bool` — `canView` + (올린 사람 `aFile.nMemberIdx` · 업무 작성자 · 관리자)
  - `canDeleteComment( Array $aTask, Array $aComment, Array $aMember ) : bool` — `canView` + (댓글 작성자 · 관리자)
  - `isOverdue( Array $aTask, String $dToday ) : bool` — `$dToday` 는 `Y-m-d`

- [ ] **Step 1: 테스트 스크립트 작성** — `tests/task/TaskPolicyTest.php`
  맨 위 `require __DIR__.'/../../vendor/autoload.php';`, 작은 `check( String $cName, bool $bOk )` 함수로 실패 시 이름 출력 + 실패 수 집계, 끝에 `exit($nFail > 0 ? 1 : 0)`.
  고정 데이터 : 회원 `$aKim`(nIdx 1, 부서 10, USER), `$aLee`(2, 부서 10, USER), `$aPark`(3, 부서 20, USER), `$aAdmin`(9, 부서 30, ADMIN), `$aNoDept`(4, 부서 0, USER).
  반드시 들어갈 확인 (이름 = 확인 내용):
  ```php
  // 나만 보기 개인 할 일 (김 작성)
  check('개인-본인 열람',          TaskPolicy::canView($aPrivKim, $aKim));
  check('개인-같은부서 불가',      !TaskPolicy::canView($aPrivKim, $aLee));
  check('개인-관리자도 불가',      !TaskPolicy::canView($aPrivKim, $aAdmin));
  check('개인-요약 제외',          !TaskPolicy::canSummary($aPrivKim));
  check('개인-남이 상태변경 불가', !TaskPolicy::canMove($aPrivKim, $aAdmin));
  // 부서 공개 개인 할 일 (김, 부서 10)
  check('공개-같은부서 열람',      TaskPolicy::canView($aShareKim, $aLee));
  check('공개-다른부서 불가',      !TaskPolicy::canView($aShareKim, $aPark));
  check('공개-관리자 열람',        TaskPolicy::canView($aShareKim, $aAdmin));
  check('공개-요약 포함',          TaskPolicy::canSummary($aShareKim));
  check('공개-같은부서도 상태변경 불가', !TaskPolicy::canMove($aShareKim, $aLee));
  // 부서 10 의 부서 프로젝트 업무 (작성 이, 담당 김)
  check('부서PJ-같은부서 드래그',  TaskPolicy::canMove($aDeptTask, $aLee));
  check('부서PJ-다른부서 열람불가', !TaskPolicy::canView($aDeptTask, $aPark));
  check('부서PJ-다른부서 요약가능', TaskPolicy::canSummary($aDeptTask));
  check('부서PJ-다른부서 첨부불가', !TaskPolicy::canAttach($aDeptTask, $aPark));
  check('부서PJ-담당자 내용수정',  TaskPolicy::canEdit($aDeptTask, $aKim));
  check('부서PJ-담당자 삭제불가',  !TaskPolicy::canDelete($aDeptTask, $aKim));
  check('부서PJ-부서없는직원 불가', !TaskPolicy::canView($aDeptTask, $aNoDept));
  // 전사 프로젝트 업무
  check('전사PJ-다른부서 드래그',  TaskPolicy::canMove($aCompTask, $aPark));
  check('전사PJ-다른부서 내용수정불가', !TaskPolicy::canEdit($aCompTask, $aPark));
  check('전사PJ-다른부서 첨부가능', TaskPolicy::canAttach($aCompTask, $aPark));
  // 삭제된 프로젝트의 업무
  check('삭제PJ-열람불가',         !TaskPolicy::canView($aDelPjTask, $aAdmin));
  check('삭제PJ-요약제외',         !TaskPolicy::canSummary($aDelPjTask));
  // 프로젝트 관리
  check('PJ관리-만든사람',         TaskPolicy::canManageProject($aDeptPj, $aLee));
  check('PJ관리-같은부서원 불가',  !TaskPolicy::canManageProject($aDeptPj, $aKim));
  check('PJ관리-관리자',           TaskPolicy::canManageProject($aDeptPj, $aAdmin));
  // 첨부·댓글 삭제
  check('첨부삭제-올린사람',       TaskPolicy::canDeleteFile($aCompTask, ['nMemberIdx' => 3], $aPark));
  check('첨부삭제-제3자 불가',     !TaskPolicy::canDeleteFile($aCompTask, ['nMemberIdx' => 1], $aPark));
  check('댓글삭제-제3자 불가',     !TaskPolicy::canDeleteComment($aCompTask, ['nMemberIdx' => 1], $aPark));
  // 지연 (오늘 2026-12-04)
  check('지연-어제 진행중',        TaskPolicy::isOverdue(['emStatus'=>'DOING','dDue'=>'2026-12-03'], '2026-12-04'));
  check('지연-오늘은 아님',        !TaskPolicy::isOverdue(['emStatus'=>'TODO','dDue'=>'2026-12-04'], '2026-12-04'));
  check('지연-보류 아님',          !TaskPolicy::isOverdue(['emStatus'=>'HOLD','dDue'=>'2026-12-01'], '2026-12-04'));
  check('지연-완료 아님',          !TaskPolicy::isOverdue(['emStatus'=>'DONE','dDue'=>'2026-12-01'], '2026-12-04'));
  check('지연-마감없음 아님',      !TaskPolicy::isOverdue(['emStatus'=>'TODO','dDue'=>null], '2026-12-04'));
  ```
- [ ] **Step 2: 실행해서 실패 확인**
  Run: `/c/php74/php tests/task/TaskPolicyTest.php` (서버에서는 `docker compose exec app php tests/task/TaskPolicyTest.php`)
  Expected: `Class "App\task\TaskPolicy" not found` 오류
- [ ] **Step 3: `app/task/TaskPolicy.php` 구현** (위 Interfaces 규칙 그대로, 비교는 모두 `intval()`)
- [ ] **Step 4: 다시 실행** → Expected: 실패 0, 종료 코드 0, 마지막 줄 `OK (N건)` 류 출력
- [ ] **Step 5: 커밋** `Hong 업무 권한·지연 판정 로직과 테스트 추가`

> 새 클래스 파일을 추가하므로 Docker 서버는 `docker compose up -d --build` 가 필요한지 README 기준 확인 (클래스 추가는 autoload psr-4 라 재빌드 불필요, 삭제·이름 변경만 필요).

---

### Task 3: 메뉴 · 내 할 일 · 프로젝트 목록 (첫 화면 묶음)

**Files:**
- Create: `app/task/ProjectModel.php`, `app/task/TaskModel.php`, `app/task/TaskController.php`
- Create: `tpl/pc/task/inc/tabs.php`, `tpl/pc/task/index.php`, `tpl/pc/task/project.php`
- Modify: `tpl/pc/inc/header.php:16-19` (메뉴), 사이드바 메뉴 배지 (메신저 배지 `chatUnreadBadge` 와 같은 방식)

**Interfaces:**
- Consumes: `TaskPolicy` 전부
- Produces:
  - `ProjectModel::getProject( int $nIdx ) : ?Array`
  - `ProjectModel::getList( Array $aMember, String $cFilter ) : Array` — `$cFilter` `'OPEN'|'CLOSE'`, 볼 수 있는 것만, 각 행에 `nTotal`, `nDone` (삭제 업무 제외, 나만 보기는 프로젝트 업무가 아니므로 해당 없음)
  - `ProjectModel::save( Array $aMember, int $nIdx, Array $aParam ) : int` — `$nIdx = 0` 이면 등록(`nDeptIdx` = 작성자 부서), 반환 번호
  - `ProjectModel::setClose( int $nIdx, String $emClose ) : bool`, `ProjectModel::remove( int $nIdx ) : bool` (논리 삭제)
  - `TaskModel::getTask( int $nIdx ) : ?Array` — 공통 업무 형태(조인 포함)
  - `TaskModel::getMyList( int $nMemberIdx, bool $bDone ) : Array` — 내가 담당인 업무(삭제·삭제된 프로젝트 제외). `$bDone=false` : `DONE` 아닌 것, `$bDone=true` : 최근 30일 `dtDone`
  - `TaskModel::insertTask( Array $aParam ) : int` — `dtDate` 자동, 반환 번호
  - `TaskModel::changeStatus( int $nIdx, String $emStatus ) : bool` — **DONE 으로 새로 바뀐 경우에만 true**
    - DONE 으로 : `UPDATE ... SET emStatus='DONE', dtDone=NOW() WHERE nIdx=? AND emStatus<>'DONE'` 영향 행 1 이면 true
    - 그 외 : `emStatus=?, dtDone=NULL` , 항상 false
  - `TaskModel::countMyOpen( int $nMemberIdx ) : int` — 내 담당 중 `TODO`·`DOING`·`HOLD`
  - 컨트롤러 : `index()`, `project()`, `quickAddProc()`(제목만 → 개인 할 일, 담당자=작성자), `statusProc()`(nIdx, emStatus → `canMove` 확인 후 `changeStatus`), `projectSaveProc()`, `projectCloseProc()`, `projectDeleteProc()`, `myCount()`
  - `protected function fail( String $cMsg ) : void` (캘린더와 동일)
  - 이후 Task 들은 `statusProc()` 안의 "DONE 으로 바뀜" 분기에 알림을 붙인다 (Task 6)

- [ ] **Step 1: 모델·컨트롤러·뷰 작성** — 화면 배치·문구는 spec 3-5 ①② 그대로. 탭(`inc/tabs.php`) 은 세 화면 공통. 메뉴 `[ 'task', '/task', 'fa-tasks', '업무', false ]`
- [ ] **Step 2: 문법 확인**
  Run: `for f in app/task/*.php tpl/pc/task/*.php tpl/pc/task/inc/*.php; do /c/php74/php -l $f; done`
  Expected: 모두 `No syntax errors detected`
- [ ] **Step 3: 브라우저 확인 (로컬)**
  - 빠른 입력으로 할 일 3개 → 목록에 "개인"으로 표시, 사이드바 배지 3
  - 체크 → 목록에서 빠지고 배지 2, "완료한 업무 보기" 에 나타남
  - 마감일 지난 업무(DB 에서 `dDue` 직접 수정) 빨간색 + 맨 위, 보류 업무는 아래 "보류" 묶음
  - 부서 프로젝트·전사 프로젝트 생성 → 다른 부서 계정으로 로그인 시 전사만 보임
  - 같은 부서원은 종료/삭제 버튼이 안 보이고, 주소로 `projectDeleteProc` 호출 시 거부 메시지
- [ ] **Step 4: Task 2 테스트 재실행** → 통과 유지
- [ ] **Step 5: 커밋** `Hong 업무 메뉴에 내 할 일과 프로젝트 목록 화면 추가`

---

### Task 4: 업무 상세 모달 (등록·수정·삭제·댓글·담당자·알림 대상)

**Files:**
- Create: `app/task/TaskCommentModel.php`, `tpl/pc/task/inc/modal.php`, `public/js/task.js`
- Modify: `app/task/TaskModel.php`, `app/task/TaskController.php`, `tpl/pc/task/index.php`

**Interfaces:**
- Consumes: `TaskPolicy::canView/canEdit/canDelete/canDeleteComment`, `TaskModel::getTask`, `ProjectModel::getProject`
- Produces:
  - `TaskModel::updateTask( int $nIdx, Array $aParam ) : bool`, `TaskModel::removeTask( int $nIdx ) : bool`
  - `TaskModel::getNotifyIdx( int $nTaskIdx ) : Array` (int 배열), `TaskModel::setNotify( int $nTaskIdx, Array $aMemberIdx ) : void` (전부 지우고 다시 넣기)
  - `TaskModel::getCandidates( int $nProjectIdx ) : Array` — `[ nIdx, cName, cPosition, cDeptName ]`, `emUse='Y'` 만. 부서 프로젝트 → 그 부서원, 전사·개인(0) → 전 직원
  - `TaskCommentModel::getList( int $nTaskIdx ) : Array`, `insert( int $nTaskIdx, int $nMemberIdx, String $cContent ) : int`, `getComment( int $nIdx ) : ?Array`, `remove( int $nIdx ) : bool`
  - 컨트롤러 : `get()`(업무 + 댓글 + 알림 대상 + 첨부 목록 자리 `aFile => []` + 권한 플래그 `bEdit`·`bMove`·`bDelete`·`bAttach`), `saveProc()`, `deleteProc()`, `commentProc()`, `commentDeleteProc()`, `memberList()`, `view()`(알림 링크 : 프로젝트 업무면 `/task/board?nProjectIdx=..&nOpen=..`, 개인이면 `/task?nOpen=..` 로 이동, 볼 권한 없으면 알림 후 `/task`)
  - `task.js` : `TaskModal.open( nIdx )`, `TaskModal.openNew( nProjectIdx )`, 저장·삭제 후 `document` 에 `task:changed` 이벤트 발생 (화면들이 이 이벤트로 새로고침)
- 저장 검증 (`saveProc`)
  - 제목 1~200자, 상태·우선순위 ENUM 밖이면 거부, `dDue` 는 빈 값 또는 유효한 `Y-m-d`
  - 개인 할 일 : 담당자 강제 = 작성자, `emShare` Y/N
  - 프로젝트 업무 : 담당자 0 또는 `getCandidates` 안의 사람, 새 업무는 `canEditProject` 필요, 종료·삭제된 프로젝트엔 등록 불가
  - 알림 대상 : `getCandidates` 안의 사람만 남김 (본인 포함 가능 — 발송 시 건너뜀)
  - 수정 시 상태가 바뀌면 `changeStatus` 를 거침 (Task 6 알림 분기 공유), `canMove` 없으면 상태 변경 무시

- [ ] **Step 1: 구현**
- [ ] **Step 2: `php -l` (Task 3 Step 2 명령)** → 오류 없음
- [ ] **Step 3: 브라우저 확인**
  - 개인 할 일 열기 → 담당자 칸 없음, "부서 공개" 체크 저장 → 같은 부서 계정에서 주소 `/task/get?nIdx=` 로 조회 가능, 다른 부서 계정은 거부
  - 나만 보기 할 일을 관리자 계정으로 `/task/get?nIdx=` → 거부
  - 프로젝트 업무 담당자 후보에 퇴사자(`emUse='N'`) 없음, 부서 프로젝트는 그 부서원만
  - 개발자도구로 다른 부서 사람 번호를 담당자로 보내기 → 거부
  - 댓글 작성·삭제, 남의 댓글 삭제 버튼 없음 + 주소 호출 거부
  - `/task/view?nIdx=` 로 들어가면 해당 업무 모달이 열린 채 표시
- [ ] **Step 4: 커밋** `Hong 업무 상세 창에서 등록·수정·댓글·담당자 지정이 가능하도록 추가`

---

### Task 5: 프로젝트 칸반

**Files:**
- Create: `tpl/pc/task/board.php`, `public/plugins/sortablejs/Sortable.min.js` (SortableJS 1.15.x 공식 배포 min 파일, 라이선스 주석 유지)
- Modify: `app/task/TaskModel.php`, `app/task/TaskController.php`

**Interfaces:**
- Consumes: `TaskModal` (`task.js`), `TaskPolicy::canViewProject/canEditProject/canMove`, `TaskModel::changeStatus`
- Produces:
  - `TaskModel::getBoard( int $nProjectIdx, int $nAssignIdx, String $emPriority, int $nDoneLimit ) : Array` — `[ 'TODO' => [...], 'DOING' => [...], 'HOLD' => [...], 'DONE' => [...] ]`, 각 칸 `nSort ASC, nIdx DESC`, `DONE` 은 `dtDone DESC` 로 `$nDoneLimit`(50) 건
  - `TaskModel::reorder( int $nProjectIdx, String $emStatus, Array $aIdx ) : void` — `$aIdx` 순서대로 `nSort = 위치 × 10` (그 프로젝트·그 상태의 업무 번호만 반영, 나머지 무시)
  - 컨트롤러 : `board()`(볼 수 없는 프로젝트면 알림 후 `/task/project`), `boardData()`(JSON), `moveProc()` — 입력 `nIdx`, `emStatus`, `aOrder[]`(옮긴 칸의 새 순서). `canMove` 확인 → 상태가 달라졌으면 `changeStatus` → `reorder`

- [ ] **Step 1: 구현** — 카드 표시·필터·"더 보기"는 spec 3-5 ②. 종료된 프로젝트는 드래그·추가 비활성(보기만)
- [ ] **Step 2: `php -l`** → 오류 없음
- [ ] **Step 3: 브라우저 확인**
  - 카드 4칸 사이 드래그 → 새로고침해도 칸·순서 유지
  - 같은 칸 안 순서 바꾸기 유지
  - 다른 부서 계정으로 부서 프로젝트 `/task/board?nProjectIdx=` → 거부, `moveProc` 직접 호출 → 거부
  - 담당자·우선순위 필터, 완료 50건 초과 시 "더 보기"
  - 카드 클릭 → 모달, 모달에서 저장하면 보드 갱신
- [ ] **Step 4: 커밋** `Hong 프로젝트 업무를 칸반으로 보고 드래그로 상태를 바꿀 수 있도록 추가`

---

### Task 6: 완료 메신저 알림

**Files:**
- Create: `app/task/TaskNotifier.php`
- Modify: `app/task/TaskController.php` (`statusProc`, `moveProc`, `saveProc` 의 DONE 분기)

**Interfaces:**
- Consumes: `TaskModel::changeStatus`(true 일 때만 호출), `TaskModel::getNotifyIdx`, `ChatModel::getOrCreateDirect( int $nMe, int $nOther ) : int`, `ChatModel::addMessage( int $nRoomIdx, int $nMemberIdx, String $emType, String $cContent ) : int`
- Produces: `TaskNotifier::sendDone( Array $aTask, Array $aMember ) : int` — 보낸 건수
  - 받는 사람 = 알림 대상 − 본인 − `emUse='N'`
  - 내용 : `✅ [프로젝트명 또는 개인] "제목" 업무를 완료했습니다. ` + 링크 `https://현재호스트/task/view?nIdx=번호` (`$_SERVER['HTTP_HOST']` + 요청 scheme, 리버스 프록시 뒤면 `HTTP_X_FORWARDED_PROTO` 우선)
  - `emType = 'TEXT'`, 보낸 사람 = `$aMember['nIdx']`
  - 사람별로 `try/catch` — 실패해도 다음 사람 계속, 예외를 밖으로 던지지 않음

- [ ] **Step 1: 구현**
- [ ] **Step 2: `php -l`** → 오류 없음
- [ ] **Step 3: 브라우저 확인 (계정 3개 : 김·이·박)**
  - 김의 업무에 알림 대상 이·박 → 김이 완료 → 이·박 메신저 배지 +1, 메시지 링크로 업무 열림
  - 같은 업무 다시 저장 → 추가 메시지 없음
  - 완료 → 진행 중 → 완료 → 메시지 한 번 더
  - 체크박스 빠르게 두 번, 두 브라우저에서 동시에 완료 칸으로 드래그 → 메시지 1건
  - 알림 대상 없음 → 메시지 없음, 정상 완료
  - 알림 대상 중 한 명을 퇴사 처리 → 그 사람만 건너뜀
- [ ] **Step 4: 커밋** `Hong 업무 완료 시 지정한 사람에게 메신저로 알림이 가도록 추가`

---

### Task 7: 첨부파일

**Files:**
- Create: `app/task/TaskFileModel.php`
- Modify: `app/task/TaskController.php`, `tpl/pc/task/inc/modal.php`, `public/js/task.js`, `app/task/TaskModel.php` (목록 쿼리 `nFileCnt`), `tpl/pc/task/board.php` (📎)

**Interfaces:**
- Consumes: `TaskPolicy::canView/canAttach/canDeleteFile`
- Produces:
  - `TaskFileModel::getList( int $nTaskIdx ) : Array`, `getFile( int $nIdx ) : ?Array`(업무 번호 포함), `insert( int $nTaskIdx, int $nMemberIdx, String $cOrgName, String $cSaveName, int $nSize ) : int`, `count( int $nTaskIdx ) : int`, `remove( int $nIdx ) : bool`, `addDown( int $nIdx ) : void`
  - 컨트롤러 : `fileUpload()`(POST `aFile[]`, ajax → 실패도 JSON), `fileDelete()`, `download()`; 파일 디렉터리 `__DIR__.'/../../files/task/'`
  - 업로드 검사는 `BoardController::collectUploads` 와 같은 규칙이지만 **`alertMove` 대신 `fail()` JSON** 으로. 기존 + 새 파일 수가 `nFileMaxCnt` 초과면 전체 거부
  - 다운로드 저장 경로 검증 정규식 `#^\d{6}/[a-f0-9]{32}\.dat$#`, 헤더는 `BoardController::download` 와 동일
  - `TaskFileModel::remove` 는 행 삭제 후 실제 파일도 `unlink` (업무 자체 논리 삭제 때는 파일 유지)
  - `get()` 응답의 `aFile` 채우기

- [ ] **Step 1: 구현** — 새 업무는 저장 전 첨부 영역에 "저장 후 첨부할 수 있습니다." 표시
- [ ] **Step 2: `php -l`** → 오류 없음
- [ ] **Step 3: 브라우저 확인**
  - 한글 이름 파일 업로드·다운로드 → 원래 이름으로 받아짐, 카드에 📎
  - 6번째 파일 거부, 21MB 거부, `a.php.jpg` 거부
  - 다른 부서 계정으로 부서 프로젝트 업무 첨부 `/task/download?nIdx=` → 거부
  - 남이 올린 파일 삭제 버튼 없음(업무 작성자·관리자 제외) + 주소 호출 거부
  - `files/task/` 아래 파일이 웹 주소로 직접 열리지 않음
- [ ] **Step 4: 커밋** `Hong 업무에 파일을 첨부할 수 있도록 추가`

---

### Task 8: 부서 현황

**Files:**
- Create: `tpl/pc/task/dept.php`
- Modify: `app/task/TaskModel.php`, `app/task/ProjectModel.php`, `app/task/TaskController.php`

**Interfaces:**
- Consumes: `TaskPolicy::canSummary/canView/canViewProject/isOverdue`
- Produces:
  - `TaskModel::getDeptStat( int $nDeptIdx, String $dToday, String $dWeekStart ) : Array` — 그 부서 `emUse='Y'` 직원마다 `[ nIdx, cName, cPosition, nTodo, nDoing, nHold, nOverdue, nWeekDone ]`. 대상 업무 = 담당자가 그 부서원 + 요약 공개 조건(SQL 로 : 삭제 아님, 나만 보기 아님, 프로젝트 삭제 아님). `$dWeekStart` = 이번 주 월요일
  - `TaskModel::getMemberSummary( int $nMemberIdx ) : Array` — 그 사람 담당 요약 공개 업무 (미완료 + 최근 30일 완료)
  - `ProjectModel::getDeptProgress( int $nDeptIdx ) : Array` — 그 부서의 부서 프로젝트 + 그 부서원 담당 업무가 있는 전사 프로젝트, `[ nIdx, cName, emScope, nDeptIdx, nTotal, nDone ]`, 종료·삭제 제외
  - 컨트롤러 : `dept()` — `nDeptIdx` 없으면 내 부서(내 부서가 0 이면 `TBL_DEPT` 첫 부서), `emUse='Y'` 부서만 허용. `memberTasks()`(JSON, 이름 클릭용). 각 행에 `bLink` = `canView`(업무) / `canViewProject`(프로젝트) 를 서버에서 계산해 뷰는 그대로 씀

- [ ] **Step 1: 구현** — 표·드롭다운은 spec 3-5 ③
- [ ] **Step 2: `php -l`** → 오류 없음
- [ ] **Step 3: 브라우저 확인**
  - 숫자 대조 : 직원 1명의 할 일·진행 중·보류·지연·이번 주 완료를 DB 에서 직접 세어 화면과 일치
  - 김의 나만 보기 할 일 → 어떤 계정(관리자 포함)의 현황에도 안 셈, 부서 공개로 바꾸면 셈
  - 다른 부서 선택 → 숫자·제목 보임, 다른 부서 부서 프로젝트의 업무 제목은 링크 아님
  - 부서 없는 계정 로그인 → 화면 깨지지 않고 첫 부서 표시
- [ ] **Step 4: 커밋** `Hong 부서별 업무 현황을 볼 수 있는 화면 추가`

---

### Task 9: 대시보드 "최근 완료된 업무"

**Files:**
- Modify: `app/IndexController.php`, `tpl/pc/index.php` (마지막 `</div>` row 안, "안 읽은 메시지" 카드 뒤), `app/task/TaskModel.php`, `app/task/TaskController.php`

**Interfaces:**
- Consumes: `TaskPolicy::canView`
- Produces:
  - `TaskModel::getRecentDone( int $nDeptIdx, String $dtFrom, int $nLimit ) : Array` — 요약 공개 조건 + `dtDone >= $dtFrom`, `$nDeptIdx = 0` 이면 전체, 아니면 담당자 현재 부서. `dtDone DESC`
  - 컨트롤러 `recentDone()` — `nDeptIdx` 받아 JSON `[ result, aList: [ nIdx, cTitle, cProjectName, cAssignName, cAssignDeptName, dtDone, bLink ] ]`, 7일·10건
  - `IndexController::index()` 에 첫 화면 값 `aRecentDone`, `nDoneDept`(직원 = 내 부서, 관리자 = 0), `aDeptList`(드롭다운) 추가
- 완료 시각 표시 : 오늘이면 `오늘 H:i`, 아니면 `m/d`

- [ ] **Step 1: 구현** — 카드 모양은 기존 카드와 동일(`col-lg-6`, `card card-outline card-main`), 드롭다운 변경 시 ajax 로 목록만 교체
- [ ] **Step 2: `php -l app/IndexController.php tpl/pc/index.php` 등** → 오류 없음
- [ ] **Step 3: 브라우저 확인**
  - 직원 첫 화면 = 내 부서, 관리자 첫 화면 = 전체(부서명 표시)
  - 드롭다운으로 다른 부서·전체 전환, 새로고침하면 기본값으로 돌아옴
  - 나만 보기 할 일 완료 → 관리자 "전체" 에도 안 나옴
  - 완료를 진행 중으로 되돌리면 목록에서 빠짐, 8일 전 완료(DB 수정)는 안 나옴
  - 볼 권한 없는 업무 제목은 링크 아님
- [ ] **Step 4: 커밋** `Hong 대시보드에서 최근 완료된 업무를 볼 수 있도록 카드 추가`

---

### Task 10: 마무리 점검

- [ ] **Step 1:** `/c/php74/php tests/task/TaskPolicyTest.php` → 통과
- [ ] **Step 2:** 전체 `php -l` (`app/`, `tpl/pc/task/`) → 오류 없음
- [ ] **Step 3:** Review Focus 5개 항목을 한 번씩 브라우저로 재확인
- [ ] **Step 4:** spec 의 각 절(3-1 ~ 3-7, 6)에 대응하는 화면·동작이 있는지 대조, 빠진 것 보고
