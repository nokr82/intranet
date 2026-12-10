# 업무 관리 (할 일 목록 + 이슈 트래킹) 설계

작성일 : 2026-12-04

## 1. 목적

인트라넷에 "업무" 메뉴를 추가해 업무 진행 상황을 한눈에 파악할 수 있게 한다.

두 가지 요구를 모두 충족해야 한다.

- **직원 개인** : 내가 해야 할 일을 한곳에서 관리 (개인 할 일 + 프로젝트에서 배정받은 일)
- **부서** : 부서원이라면 누구나 우리 부서의 업무 현황(누가 무엇을 하고 있고, 무엇이 밀렸는지)을 볼 수 있음. 다른 부서 현황도 요약 수준으로 볼 수 있음

### 목표

- 개인 할 일과 프로젝트 이슈를 하나의 "업무"로 다룬다
- 프로젝트는 칸반(할 일 / 진행 중 / 완료)으로 진행 상황을 본다
- 부서 현황 화면에서 사람별 건수·지연 건수, 프로젝트별 진행률을 본다
- 대시보드에서 최근 완료된 업무 내역을 본다
- 업무에 파일을 첨부할 수 있다
- 업무 완료 시, 업무마다 지정한 사람에게 메신저로 알림을 보낼 수 있다 (선택 사항)

### 하지 않는 것 (이번 범위 밖)

- 하위 업무, 업무 간 선후 관계, 간트 차트
- 작업 시간 기록, 공수 산정
- 상태 단계 사용자 정의 (4단계 고정)
- 첨부파일 미리보기 (이미지 썸네일 등), 댓글 첨부
- 완료 외의 알림 (배정 알림, 마감 임박 알림 등)

### 실패로 보는 경우

- 개인 할 일이 본인 의사와 관계없이 부서에 노출되는 경우 → 아무도 개인 할 일을 쓰지 않게 됨
- 상태 갱신이 번거로워 실제와 화면이 어긋나는 경우 → 드래그 한 번 / 클릭 한 번으로 상태가 바뀌어야 함
- 알림 받을 사람을 반드시 골라야 하는 경우 → 알림은 선택 사항

## 2. 검토한 방법

| 방법 | 내용 | 장단점 |
|---|---|---|
| **A. 업무 테이블 하나로 통합 (선택)** | `TBL_TASK` 하나. 프로젝트 번호가 0 이면 개인 할 일, 있으면 프로젝트 이슈 | 내 할 일·부서 현황이 한 테이블 조회로 끝남. 개인 할 일에는 안 쓰는 칸이 조금 생김 |
| B. 개인 할 일 / 프로젝트 이슈 분리 | `TBL_TODO` 와 `TBL_ISSUE` 따로 | 각각은 단순하지만 내 할 일·부서 현황에서 두 테이블을 합쳐야 하고, 개인 할 일을 이슈로 옮기려면 데이터 이동이 필요 |
| (제외) 게시판 확장 | 게시글에 상태 칸 추가 | 담당자·마감일·칸반을 담기 어려움 |

사용자가 A 를 선택. 개인 관리와 부서 현황 파악이 결국 같은 데이터를 다르게 보는 것이라 한 테이블이 맞다.

## 3. 결정 사항

### 3-1. 권한 모델

현재 회원 권한은 `ADMIN` / `USER` 두 가지뿐이고 팀장 개념이 없다. **새 권한을 만들지 않는다.**

- 부서 현황과 대시보드 완료 내역은 **전 직원이 모든 부서를 볼 수 있다** (읽기 전용 요약, 아래 3-2 "요약 공개")
- 업무 상세·칸반·수정은 기존 공개 범위(3-2)대로 제한한다

### 3-2. 공개 범위

**프로젝트** (만들 때 선택, 캘린더 `emScope` 와 같은 방식)

| 범위 | 볼 수 있는 사람 | 수정(업무 등록·드래그) 가능한 사람 |
|---|---|---|
| `DEPT` 부서 | 등록 당시 만든 사람 부서의 부서원 | 같은 부서원 |
| `COMPANY` 전사 | 전 직원 | 전 직원 |

- 프로젝트 자체의 이름·설명 수정, 종료, 삭제 : 만든 사람 또는 관리자
- 관리자는 모든 프로젝트를 볼 수 있다

**업무**

- 프로젝트 업무 : 프로젝트를 볼 수 있으면 업무도 볼 수 있다
- 개인 할 일 (프로젝트 없음)
  - 담당자 = 만든 사람 본인 (다른 사람에게 배정하려면 프로젝트를 쓴다) ← 설계자 판단
  - 기본은 "나만 보기"
  - "부서 공개" 체크 시 같은 부서원이 볼 수 있고 부서 현황 집계에 포함된다
  - "나만 보기" 개인 할 일은 **관리자도 볼 수 없다** (3-3 의 관리자 권한도 볼 수 있는 업무에만 적용)

**요약 공개** (부서 현황·대시보드 완료 내역 전용)

- 대상 : "나만 보기" 개인 할 일을 뺀 모든 업무 (부서·전사 프로젝트 업무 + 부서 공개 개인 할 일), 삭제 제외
- 전 직원에게 보이는 항목 : 업무 제목 · 프로젝트명 · 담당자(부서) · 상태 · 마감일 · 완료 시각, 그리고 건수·진행률
- 보이지 않는 것 : 업무 내용 · 첨부 · 댓글 · 칸반 (상세 권한이 없으면)
- 화면에서 업무 제목은 **상세를 볼 수 있을 때만 링크**, 아니면 글자만 표시
- 즉 "요약 볼 수 있음(canSummary)" 과 "상세 볼 수 있음(canView)" 을 구분해서 판정한다

### 3-3. 수정·삭제 권한

| 동작 | 가능한 사람 |
|---|---|
| 업무 내용 수정 | 작성자, 담당자, 관리자 |
| 상태 변경 (칸반 드래그 포함) | 프로젝트 업무 : 그 프로젝트를 수정할 수 있는 사람 전부 / 개인 할 일 : 본인 |
| 업무 삭제 | 작성자, 관리자 (논리 삭제 `emDel`) |
| 댓글 작성 | 업무를 볼 수 있는 사람 |
| 댓글 삭제 | 댓글 작성자, 관리자 |

### 3-4. 업무 항목

- 제목 (필수), 내용 (일반 텍스트)
- 상태 : `TODO` 할 일 / `DOING` 진행 중 / `HOLD` 보류 / `DONE` 완료 — 4단계 고정
  - 보류 : 다른 사람의 회신·결정을 기다리는 등 지금 진행할 수 없는 업무
- 우선순위 : `HIGH` 높음 / `NORMAL` 보통 (기본) / `LOW` 낮음
- 담당자 : 1명. 프로젝트 업무는 미지정 가능
  - 고를 수 있는 사람 : 부서 프로젝트는 그 부서원, 전사 프로젝트는 전 직원 (`emUse = 'Y'` 만)
- 마감일 : 날짜만, 선택
- 첨부파일 : 0개 이상 (아래 3-7)
- 완료 알림 받을 사람 : 0명 이상 (아래 3-6)

**지연** = 마감일이 오늘보다 이전이고 상태가 `TODO` 또는 `DOING` 인 업무
(보류는 지연에서 제외하고 보류 건수로 따로 센다 — 일부러 멈춘 업무를 지연으로 경고하지 않기 위함. 설계자 판단)

### 3-5. 화면

메뉴 : 사이드바 `$aMenuList` (`tpl/pc/inc/header.php`) 에 `[ 'task', '/task', 'fa-tasks', '업무', false ]` 추가.
상단 탭으로 세 화면을 오간다.

**① 내 할 일** `/task` (기본 화면)

- 나에게 배정된 미완료 업무 전부 (개인 + 프로젝트), 지연 → 마감일 빠른 순 → 마감일 없음
  - 보류 업무는 목록 아래 "보류" 묶음으로 따로 (접을 수 있음)
- 각 줄 : 체크박스(누르면 완료) · 제목 · 프로젝트명(없으면 "개인") · 우선순위 · 마감일(지연은 빨간색)
- 상단 빠른 입력창 : 제목만 쓰고 Enter → 개인 할 일 생성
- "완료한 업무 보기" 토글 : 최근 30일 완료 건
- 사이드바 "업무" 메뉴 옆 배지 : 내 미완료 업무 수

```
[내 할 일] [프로젝트] [부서 현황]
┌──────────────────────────────────────────────┐
│ + 할 일을 입력하고 Enter                        │
└──────────────────────────────────────────────┘
 ☐ 견적서 발송        신규 거래처 발굴  높음  12/01 ⚠
 ☐ 주간 보고 작성      개인              보통  12/05
 ☐ 회의록 정리        개인              낮음  -
                                 [완료한 업무 보기]
```

**② 프로젝트** `/task/project` → `/task/board?nProjectIdx=`

- 목록 : 볼 수 있는 프로젝트, 진행률(완료/전체) 표시. 진행 중 / 종료 필터
- 칸반 : 할 일 | 진행 중 | 보류 | 완료 4칸. 카드를 드래그해 상태·순서 변경
  - 카드 : 제목 · 담당자 · 우선순위 · 마감일 · 첨부가 있으면 📎 표시
  - 완료 칸은 최근 완료 50건까지만 표시 (오래된 건 "더 보기")
  - 필터 : 담당자, 우선순위
- 카드 클릭 → 업무 상세 (모달) : 항목 수정 + 첨부 + 댓글

**③ 부서 현황** `/task/dept`

- 대상 업무 : 담당자가 이 부서원인 업무 중 볼 수 있는 것 (나만 보기 개인 할 일 제외, 삭제 제외)
  - 전사 프로젝트 업무도 담당자가 이 부서원이면 포함
- 집계 대상은 "요약 공개" 업무 (3-2)
- 기본은 내 부서, **부서 선택 드롭다운은 전 직원에게 표시** (`emUse = 'Y'` 부서)
- 사람별 : 할 일 · 진행 중 · 보류 · 지연 · 이번 주(월~일) 완료 건수. 이름 클릭 → 그 사람의 업무 목록 (요약 항목만, 제목 링크는 상세 권한 있을 때만)
- 프로젝트별 : 이 부서의 부서 프로젝트 + 이 부서원이 담당한 업무가 있는 전사 프로젝트 진행률 (프로젝트명 링크도 볼 권한 있을 때만)

```
[영업팀 현황]                          부서: [영업팀 ▼]
 이름      할 일   진행 중   보류   지연   이번 주 완료
 김철수      3       2       1     1 ⚠       4
 이영희      1       4       0     0         2
───────────────────────────────────────
 프로젝트            진행률
 신규 거래처 발굴    ██████░░░░ 60%  (6/10)
```

**④ 대시보드 카드** `/` (기존 `IndexController::index`, `tpl/pc/index.php`)

기존 카드(최근 공지·최근 글·오늘 일정·안 읽은 메시지) 아래에 **"최근 완료된 업무"** 카드를 추가한다 (`col-lg-6`, 다른 카드와 같은 모양).

- 대상은 "요약 공개" 업무 (3-2) — 나만 보기 개인 할 일은 관리자에게도 제외
- 카드 오른쪽 위에 범위 선택 드롭다운 : `전체` / `각 부서명…` (내 부서가 맨 위)
  - **직원 기본값 = 내 부서**, **관리자 기본값 = 전체**. 누구나 아무 부서·전체로 바꿀 수 있음
  - 부서 = 담당자의 현재 부서
  - 전체 또는 다른 부서일 때는 담당자 이름 옆에 부서명 표시
  - 선택은 저장하지 않음 — 대시보드를 열 때마다 기본값으로 시작 ← 설계자 판단
  - 범위를 바꾸면 카드만 다시 불러옴 (ajax `/task/recentDone?nDeptIdx=` , 0 = 전체, 페이지 새로고침 없음)
- 최근 7일 안에 완료된 업무, `dtDone` 최신순 최대 10건
- 각 줄 : 완료한 업무 제목(상세 권한 있으면 클릭 → `/task/view`) · 프로젝트명(없으면 "개인") · 담당자 이름 · 완료 시각("오늘 14:20", "12/02")
- 오른쪽 위 "부서 현황" 링크 → `/task/dept`
- 없으면 "최근 7일 동안 완료된 업무가 없습니다."
- 완료 → 다른 상태로 되돌리면 `dtDone` 이 NULL 이 되어 목록에서 빠진다

```
┌ ✅ 최근 완료된 업무                 부서 현황 ┐
│ 견적서 발송      신규 거래처 발굴  김철수  오늘 14:20 │
│ 주간 보고 작성    개인              이영희  12/02     │
└───────────────────────────────────────────┘
```

### 3-6. 완료 알림

- 업무 등록·수정 폼에 "완료 시 알림 받을 사람" 선택 (여러 명, **선택 안 해도 됨**)
  - 고를 수 있는 사람은 담당자 후보와 같음 (개인 할 일은 전 직원 중 선택)
- 상태가 `DONE` 이 아닌 상태 → `DONE` 으로 **바뀌는 순간에만** 발송 (이미 완료인 업무를 다시 저장해도 안 감, 완료 → 진행 중 → 완료면 다시 감)
- 발송 방식 : 기존 메신저 1:1 방
  - `ChatModel::getOrCreateDirect( 완료한 사람, 받는 사람 )` 으로 방을 구하고
  - `ChatModel::addMessage( 방, 완료한 사람, 'TEXT', 내용 )`
  - **`SYSTEM` 타입이 아니라 `TEXT` 로, 보낸 사람 = 완료 처리한 사람** 으로 보낸다.
    이유 : 현재 안 읽은 수 계산(`ChatModel.php:36`, `:348`)이 `SYSTEM` 메시지를 제외하므로 `SYSTEM` 으로 보내면 배지가 안 뜬다.
  - 내용 예 : `✅ [신규 거래처 발굴] "견적서 발송" 업무를 완료했습니다. https://(사이트주소)/task/view?nIdx=123`
    (프로젝트 없으면 `[개인]`)
- 받는 사람이 완료한 사람 본인이면 건너뜀. `emUse = 'N'` 인 사람도 건너뜀
- 알림 발송이 실패해도 상태 변경은 성공으로 처리 (알림은 부가 기능)

### 3-7. 첨부파일

게시판 첨부 방식을 그대로 따른다 (`BoardController::collectUploads`, `download`, `PostModel` 의 파일 함수 참고).

- 저장 위치 : 웹 루트 밖 `files/task/YYYYMM/랜덤이름` — 직접 URL 로 못 받고 `/task/download` 로만 받음
- 제한 : `app/variables/site.php` 의 게시판 설정 그대로 (`nFileMaxSize` 20MB, 업무 1건당 `nFileMaxCnt` 5개, `aFileDenyExt` 금지 확장자)
- 올리기 : 업무 상세 모달에서 바로 올림 (업무 저장과 별개로 즉시 업로드). 새 업무는 먼저 저장한 뒤 첨부 가능 ← 설계자 판단
- 권한
  - 내려받기 : 업무를 볼 수 있는 사람
  - 올리기 : 업무 내용을 수정할 수 있는 사람 (작성자·담당자·관리자, 프로젝트 업무는 프로젝트 수정 가능자 전부)
  - 삭제 : 올린 사람, 업무 작성자, 관리자
- 업무를 삭제해도(논리 삭제) 파일은 남긴다 (게시판과 동일)

## 4. 데이터 구조

`sql/schema.sql` 에 추가. 기존 표기 규칙(`n` 숫자, `c` 문자열, `tx` 텍스트, `em` ENUM, `dt` 일시, `d` 날짜) 을 따른다.

```sql
-- 프로젝트
CREATE TABLE IF NOT EXISTS `TBL_PROJECT` (
    `nIdx`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nMemberIdx`  INT UNSIGNED NOT NULL                     COMMENT '만든 사람',
    `emScope`     ENUM('DEPT','COMPANY') NOT NULL DEFAULT 'DEPT' COMMENT '공개 범위',
    `nDeptIdx`    INT UNSIGNED NOT NULL DEFAULT 0           COMMENT '부서 프로젝트일 때 대상 부서 (만들 당시 만든 사람 부서)',
    `cName`       VARCHAR(100) NOT NULL                     COMMENT '프로젝트명',
    `txDesc`      TEXT         NOT NULL                     COMMENT '설명 (일반 텍스트)',
    `emClose`     ENUM('Y','N') NOT NULL DEFAULT 'N'        COMMENT '종료 여부',
    `emDel`       ENUM('Y','N') NOT NULL DEFAULT 'N',
    `dtDate`      DATETIME     NOT NULL,
    `dtUpdate`    DATETIME     NULL,
    PRIMARY KEY (`nIdx`),
    KEY `idx_scope` (`emDel`, `emScope`, `nDeptIdx`)
) COMMENT='업무 프로젝트';

-- 업무 (개인 할 일 + 프로젝트 이슈)
CREATE TABLE IF NOT EXISTS `TBL_TASK` (
    `nIdx`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nProjectIdx`  INT UNSIGNED NOT NULL DEFAULT 0          COMMENT '0 = 개인 할 일',
    `nMemberIdx`   INT UNSIGNED NOT NULL                    COMMENT '작성자',
    `nAssignIdx`   INT UNSIGNED NOT NULL DEFAULT 0          COMMENT '담당자 (0 = 미지정, 개인 할 일은 작성자)',
    `emShare`      ENUM('Y','N') NOT NULL DEFAULT 'N'       COMMENT '개인 할 일 부서 공개 (프로젝트 업무는 무시)',
    `cTitle`       VARCHAR(200) NOT NULL,
    `txContent`    TEXT         NOT NULL                    COMMENT '내용 (일반 텍스트)',
    `emStatus`     ENUM('TODO','DOING','HOLD','DONE') NOT NULL DEFAULT 'TODO',
    `emPriority`   ENUM('HIGH','NORMAL','LOW') NOT NULL DEFAULT 'NORMAL',
    `dDue`         DATE         NULL                        COMMENT '마감일',
    `nSort`        INT          NOT NULL DEFAULT 0          COMMENT '칸반 칸 안 순서 (작을수록 위)',
    `dtDone`       DATETIME     NULL                        COMMENT '완료 처리 일시 (DONE 에서 벗어나면 NULL)',
    `emDel`        ENUM('Y','N') NOT NULL DEFAULT 'N',
    `dtDate`       DATETIME     NOT NULL,
    `dtUpdate`     DATETIME     NULL,
    PRIMARY KEY (`nIdx`),
    KEY `idx_project` (`nProjectIdx`, `emDel`, `emStatus`, `nSort`),
    KEY `idx_assign`  (`nAssignIdx`, `emDel`, `emStatus`),
    KEY `idx_done`    (`dtDone`)                            -- 대시보드 최근 완료 목록
) COMMENT='업무';

-- 완료 알림 받을 사람
CREATE TABLE IF NOT EXISTS `TBL_TASK_NOTIFY` (
    `nTaskIdx`    INT UNSIGNED NOT NULL,
    `nMemberIdx`  INT UNSIGNED NOT NULL,
    PRIMARY KEY (`nTaskIdx`, `nMemberIdx`)
) COMMENT='업무 완료 알림 대상';

-- 업무 댓글
CREATE TABLE IF NOT EXISTS `TBL_TASK_COMMENT` (
    `nIdx`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nTaskIdx`    INT UNSIGNED NOT NULL,
    `nMemberIdx`  INT UNSIGNED NOT NULL,
    `txContent`   TEXT         NOT NULL                     COMMENT '일반 텍스트',
    `emDel`       ENUM('Y','N') NOT NULL DEFAULT 'N',
    `dtDate`      DATETIME     NOT NULL,
    PRIMARY KEY (`nIdx`),
    KEY `idx_task` (`nTaskIdx`, `nIdx`)
) COMMENT='업무 댓글';

-- 업무 첨부 (실제 파일은 웹 루트 밖 files/task/ 에 저장)
CREATE TABLE IF NOT EXISTS `TBL_TASK_FILE` (
    `nIdx`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nTaskIdx`    INT UNSIGNED NOT NULL,
    `nMemberIdx`  INT UNSIGNED NOT NULL                     COMMENT '올린 사람',
    `cOrgName`    VARCHAR(255) NOT NULL                     COMMENT '원본 파일명 (다운로드 시 이름)',
    `cSaveName`   VARCHAR(100) NOT NULL                     COMMENT '저장 경로 (files/task/ 기준, 예: 202612/랜덤.dat)',
    `nSize`       INT UNSIGNED NOT NULL DEFAULT 0,
    `nDown`       INT UNSIGNED NOT NULL DEFAULT 0,
    `dtDate`      DATETIME     NOT NULL,
    PRIMARY KEY (`nIdx`),
    KEY `idx_task` (`nTaskIdx`)
) COMMENT='업무 첨부';
```

(ENGINE / CHARSET 은 기존 테이블과 동일하게)

- 부서 현황의 "부서"는 **담당자의 현재 부서** (`TBL_MEMBER.nDeptIdx`) 로 조인해서 구한다. 부서 이동 시 업무도 새 부서 현황으로 따라간다.
- 부서 프로젝트의 `nDeptIdx` 는 캘린더와 같이 만들 당시 부서로 고정.

## 5. 코드 구성

기존 구조(`app/{폴더}/{Folder}Controller.php` → URL `/{폴더}/{메서드}`) 를 따른다.

```
app/task/TaskController.php     화면 + ajax 처리
app/task/TaskModel.php          업무 CRUD, 권한 판정(canSummary / canView / canEdit / canMove), 현황 집계
app/task/ProjectModel.php       프로젝트 CRUD, 권한 판정
app/task/TaskCommentModel.php   댓글
app/task/TaskFileModel.php      첨부
tpl/pc/task/index.php           내 할 일
tpl/pc/task/project.php         프로젝트 목록
tpl/pc/task/board.php           칸반
tpl/pc/task/dept.php            부서 현황
tpl/pc/task/inc/modal.php       업무 상세·수정 모달 (공통)
```

주요 URL (ajax 는 기존처럼 POST + JSON)

| URL | 내용 |
|---|---|
| `/task` | 내 할 일 |
| `/task/project` | 프로젝트 목록 |
| `/task/board?nProjectIdx=` | 칸반 |
| `/task/dept?nDeptIdx=` | 부서 현황 (없으면 내 부서) |
| `/task/view?nIdx=` | 업무 바로가기 (알림 링크). 프로젝트 업무면 칸반+모달, 개인이면 내 할 일+모달 |
| `/task/get` | 업무 1건 + 댓글 + 알림 대상 JSON |
| `/task/saveProc` | 업무 등록·수정 (알림 대상 포함) |
| `/task/statusProc` | 상태만 변경 (체크박스) → 완료 알림 |
| `/task/moveProc` | 칸반 드래그 : 상태 + 순서 → 완료 알림 |
| `/task/deleteProc` | 업무 삭제 |
| `/task/commentProc`, `/task/commentDeleteProc` | 댓글 |
| `/task/fileUpload`, `/task/fileDelete`, `/task/download?nIdx=` | 첨부 올리기·삭제·내려받기 |
| `/task/projectSaveProc`, `/task/projectDeleteProc` | 프로젝트 등록·수정·종료·삭제 |
| `/task/memberList?nProjectIdx=` | 담당자·알림 대상 후보 |
| `/task/myCount` | 사이드바 배지용 내 미완료 건수 |
| `/task/recentDone?nDeptIdx=` | 대시보드 최근 완료 업무 (JSON, 0 = 전체) |

- 모든 처리에서 서버가 권한을 다시 판정한다 (화면에서 숨긴 것만 믿지 않음)
- 상태가 `DONE` 으로 바뀌는지 판정은 **DB 의 이전 상태** 기준 (`UPDATE ... WHERE emStatus <> 'DONE'` 의 영향 행 수로 판정하면 동시 처리 시 중복 발송 방지)
- 출력은 기존처럼 `C::h()` 로 이스케이프, 내용은 일반 텍스트

## 6. 운영 서버 반영

`schema.sql` 하나로 설치하는 구조라 이미 설치된 서버에는 새 테이블이 자동으로 생기지 않는다.
새 테이블은 모두 `CREATE TABLE IF NOT EXISTS` 이므로, 운영 서버에서는 5개 테이블 생성문만 DB 에서 한 번 실행한다.
(설치 마법사/자동 적용 방식 도입은 이번 범위 밖 — 반영 절차를 README 업데이트 표에 한 줄 추가)

## 7. 설계자 판단으로 정한 것 (변경 가능)

- 개인 할 일은 본인만 담당 (남에게 배정하려면 프로젝트 사용)
- 상태 4단계(보류 포함) 고정, 우선순위 3단계
- 보류는 지연 집계에서 제외하고 보류 건수로 따로 표시
- 첨부는 게시판과 같은 제한 사용
- 대시보드 "최근 완료된 업무" : 최근 7일·최대 10건, 범위 선택은 저장하지 않음
- "나만 보기" 개인 할 일은 관리자에게도 대시보드·부서 현황에서 보이지 않음 (개인 할 일을 안심하고 쓰게 하기 위함)
- 칸반 드래그 라이브러리 : `public/plugins` 에 없으므로 SortableJS 를 `public/plugins/sortablejs/` 에 추가 (FullCalendar 와 같이 파일로 포함)
- 완료 칸 표시 50건 제한, "이번 주" = 월~일
- 알림은 메신저 `TEXT` 메시지로 완료 처리한 사람 이름으로 발송
- 담당자 미지정 업무는 부서 현황 사람별 표에는 안 나오고, 프로젝트 진행률에만 포함
- 종료된 프로젝트의 미완료 업무도 담당자의 "내 할 일"에 계속 나옴 (종료는 목록 정리용)
- 종료된 프로젝트의 업무는 내용 수정·첨부 올리기·삭제 불가, 상태 변경은 가능 (고치려면 프로젝트를 다시 열기)
- 삭제된 프로젝트의 업무는 모든 화면·집계에서 제외

## 8. 구현자에게 맡기는 것

- 화면 세부 디자인 (AdminLTE 기존 스타일 안에서)
- 칸반 `nSort` 재정렬 방식 (간격 두기 또는 칸 전체 재번호)
- 사이드바 배지 갱신 주기 (메신저 배지와 같은 방식이면 충분)
