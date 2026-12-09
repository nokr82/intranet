-- =====================================================================
-- 인트라넷 DB 전체 (이 파일 하나로 설치)
--   회원·부서·회사 설정 / 게시판 / 캘린더 / 메신저 + 초기 데이터
--
-- 실행 : 미리 만든 DB 를 지정해서 실행 (DB 이름은 설치마다 다를 수 있어 파일 안에 적지 않음)
--   mariadb -u root -p intranet < sql/schema.sql
--   docker exec -i intranet-db mariadb -uroot -p비밀번호 intranet < sql/schema.sql
--
-- 여러 번 실행해도 안전 : 테이블은 IF NOT EXISTS, 초기 데이터는 없을 때만 넣음
-- MySQL 5.7+ / MariaDB 10.3+ , utf8mb4
-- 명명 규칙 : 테이블 TBL_ , 컬럼 접두어 n(정수) c(문자) tx(긴글) em(enum) dt(일시)
-- =====================================================================

-- 한글 깨짐 방지 : mysql 콘솔로 실행할 때 접속 문자셋을 utf8mb4 로 맞춤
SET NAMES utf8mb4;

-- =====================================================================
-- 회원 · 부서 · 회사 설정
-- =====================================================================

-- 부서
CREATE TABLE IF NOT EXISTS `TBL_DEPT` (
    `nIdx`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cName`     VARCHAR(50)  NOT NULL                COMMENT '부서명',
    `nSort`     INT          NOT NULL DEFAULT 0      COMMENT '정렬 순서',
    `emUse`     ENUM('Y','N') NOT NULL DEFAULT 'Y'   COMMENT '사용 여부',
    `dtDate`    DATETIME     NOT NULL                COMMENT '등록일',
    PRIMARY KEY (`nIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='부서';

-- 회원
CREATE TABLE IF NOT EXISTS `TBL_MEMBER` (
    `nIdx`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cUserId`     VARCHAR(50)  NOT NULL                    COMMENT '로그인 아이디',
    `cPass`       VARCHAR(255) NOT NULL                    COMMENT '비밀번호 (password_hash)',
    `cName`       VARCHAR(50)  NOT NULL                    COMMENT '이름',
    `nDeptIdx`    INT UNSIGNED NOT NULL DEFAULT 0          COMMENT '부서 (TBL_DEPT.nIdx)',
    `cPosition`   VARCHAR(50)  NOT NULL DEFAULT ''         COMMENT '직급',
    `cPhone`      VARCHAR(20)  NOT NULL DEFAULT ''         COMMENT '연락처',
    `cEmail`      VARCHAR(100) NOT NULL DEFAULT ''         COMMENT '이메일',
    `cDuty`       VARCHAR(200) NOT NULL DEFAULT ''         COMMENT '담당 업무',
    `cIntro`      VARCHAR(200) NOT NULL DEFAULT ''         COMMENT '한 줄 소개',
    `cPhoto`      VARCHAR(100) NOT NULL DEFAULT ''         COMMENT '프로필 사진 파일명 (files/profile)',
    `emLevel`     ENUM('ADMIN','USER') NOT NULL DEFAULT 'USER' COMMENT '권한',
    `emUse`       ENUM('Y','N') NOT NULL DEFAULT 'Y'       COMMENT '사용 여부 (N : 로그인 불가)',
    `emPassChange` ENUM('Y','N') NOT NULL DEFAULT 'Y'      COMMENT '비밀번호 변경 필요 (임시 비밀번호)',
    `nLoginFail`  TINYINT UNSIGNED NOT NULL DEFAULT 0      COMMENT '연속 로그인 실패 횟수',
    `dtLoginFail` DATETIME     NULL                        COMMENT '마지막 로그인 실패 일시',
    `dtLastLogin` DATETIME     NULL                        COMMENT '마지막 로그인',
    `dtDate`      DATETIME     NOT NULL                    COMMENT '등록일',
    PRIMARY KEY (`nIdx`),
    UNIQUE KEY `uk_cUserId` (`cUserId`),
    KEY `idx_nDeptIdx` (`nDeptIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='회원';

-- 회사 설정 (key / value)
CREATE TABLE IF NOT EXISTS `TBL_SETTING` (
    `cKey`      VARCHAR(50) NOT NULL  COMMENT '설정 키',
    `txValue`   TEXT        NOT NULL  COMMENT '설정 값',
    `dtUpdate`  DATETIME    NOT NULL  COMMENT '수정일',
    PRIMARY KEY (`cKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='회사 설정';

-- =====================================================================
-- 게시판
-- =====================================================================

-- 게시판 (관리자가 만듦)
CREATE TABLE IF NOT EXISTS `TBL_BOARD` (
    `nIdx`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `cName`        VARCHAR(50)   NOT NULL                    COMMENT '게시판 이름',
    `cDesc`        VARCHAR(200)  NOT NULL DEFAULT ''         COMMENT '설명',
    `nDeptIdx`     INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '공개 범위 (0 : 전체, 그 외 : 해당 부서 + 관리자만)',
    `emWriteLevel` ENUM('ALL','ADMIN') NOT NULL DEFAULT 'ALL' COMMENT '글쓰기 권한 (ADMIN : 공지사항처럼 관리자만)',
    `emComment`    ENUM('Y','N') NOT NULL DEFAULT 'Y'        COMMENT '댓글 사용',
    `emFile`       ENUM('Y','N') NOT NULL DEFAULT 'Y'        COMMENT '첨부 사용',
    `nSort`        INT           NOT NULL DEFAULT 0          COMMENT '메뉴 정렬',
    `emUse`        ENUM('Y','N') NOT NULL DEFAULT 'Y'        COMMENT '사용 여부',
    `dtDate`       DATETIME      NOT NULL                    COMMENT '등록일',
    PRIMARY KEY (`nIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='게시판';

-- 게시글
CREATE TABLE IF NOT EXISTS `TBL_BOARD_POST` (
    `nIdx`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `nBoardIdx`    INT UNSIGNED  NOT NULL                    COMMENT '게시판 (TBL_BOARD.nIdx)',
    `nMemberIdx`   INT UNSIGNED  NOT NULL                    COMMENT '작성자 (TBL_MEMBER.nIdx)',
    `cTitle`       VARCHAR(200)  NOT NULL                    COMMENT '제목',
    `txContent`    MEDIUMTEXT    NOT NULL                    COMMENT '내용 (HTMLPurifier 정제 후 저장)',
    `emNotice`     ENUM('Y','N') NOT NULL DEFAULT 'N'        COMMENT '상단 고정 (관리자만)',
    `nHit`         INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '조회수',
    `nCommentCnt`  INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '댓글 수',
    `nFileCnt`     TINYINT UNSIGNED NOT NULL DEFAULT 0       COMMENT '첨부 수',
    `emDel`        ENUM('Y','N') NOT NULL DEFAULT 'N'        COMMENT '삭제 여부',
    `dtDate`       DATETIME      NOT NULL                    COMMENT '작성일',
    `dtUpdate`     DATETIME      NULL                        COMMENT '수정일',
    PRIMARY KEY (`nIdx`),
    KEY `idx_board_list` (`nBoardIdx`, `emDel`, `nIdx`),
    KEY `idx_nMemberIdx` (`nMemberIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='게시글';

-- 첨부파일 (실제 파일은 웹 루트 밖 files/board/ 에 저장)
CREATE TABLE IF NOT EXISTS `TBL_BOARD_FILE` (
    `nIdx`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `nPostIdx`     INT UNSIGNED  NOT NULL                    COMMENT '게시글',
    `cOrgName`     VARCHAR(255)  NOT NULL                    COMMENT '원본 파일명 (다운로드 시 이름)',
    `cSaveName`    VARCHAR(100)  NOT NULL                    COMMENT '저장 경로 (files/board/ 기준, 예: 202612/랜덤.dat)',
    `nSize`        INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '크기 (byte)',
    `nDown`        INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '다운로드 수',
    `dtDate`       DATETIME      NOT NULL,
    PRIMARY KEY (`nIdx`),
    KEY `idx_nPostIdx` (`nPostIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='게시글 첨부';

-- 댓글
CREATE TABLE IF NOT EXISTS `TBL_BOARD_COMMENT` (
    `nIdx`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `nPostIdx`     INT UNSIGNED  NOT NULL                    COMMENT '게시글',
    `nMemberIdx`   INT UNSIGNED  NOT NULL                    COMMENT '작성자',
    `txContent`    TEXT          NOT NULL                    COMMENT '내용 (일반 텍스트)',
    `emDel`        ENUM('Y','N') NOT NULL DEFAULT 'N',
    `dtDate`       DATETIME      NOT NULL,
    PRIMARY KEY (`nIdx`),
    KEY `idx_nPostIdx` (`nPostIdx`, `emDel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='게시글 댓글';

-- 좋아요 (한 사람이 글 하나에 한 번 : 다시 누르면 행 삭제)
CREATE TABLE IF NOT EXISTS `TBL_BOARD_LIKE` (
    `nPostIdx`     INT UNSIGNED  NOT NULL                    COMMENT '게시글',
    `nMemberIdx`   INT UNSIGNED  NOT NULL                    COMMENT '누른 사람',
    `dtDate`       DATETIME      NOT NULL,
    PRIMARY KEY (`nPostIdx`, `nMemberIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='게시글 좋아요';

-- 투표 (글 하나에 투표 하나)
CREATE TABLE IF NOT EXISTS `TBL_BOARD_POLL` (
    `nIdx`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `nPostIdx`     INT UNSIGNED  NOT NULL                    COMMENT '게시글',
    `emMulti`      ENUM('Y','N') NOT NULL DEFAULT 'N'        COMMENT '여러 개 선택',
    `emAnonymous`  ENUM('Y','N') NOT NULL DEFAULT 'Y'        COMMENT '무기명',
    `dtEnd`        DATETIME      NULL                        COMMENT '마감 일시 (NULL : 직접 마감할 때까지)',
    `dtClose`      DATETIME      NULL                        COMMENT '직접 마감한 시각',
    `dtDate`       DATETIME      NOT NULL,
    PRIMARY KEY (`nIdx`),
    UNIQUE KEY `uk_nPostIdx` (`nPostIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='게시글 투표';

-- 투표 후보
CREATE TABLE IF NOT EXISTS `TBL_BOARD_POLL_ITEM` (
    `nIdx`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `nPollIdx`     INT UNSIGNED  NOT NULL                    COMMENT '투표',
    `cName`        VARCHAR(100)  NOT NULL                    COMMENT '후보',
    `nSort`        TINYINT UNSIGNED NOT NULL DEFAULT 0       COMMENT '순서',
    PRIMARY KEY (`nIdx`),
    KEY `idx_nPollIdx` (`nPollIdx`, `nSort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='게시글 투표 후보';

-- 투표 기록 (무기명이어도 1인 1회를 위해 누가 골랐는지 저장, 화면에는 보내지 않음)
CREATE TABLE IF NOT EXISTS `TBL_BOARD_POLL_VOTE` (
    `nPollIdx`     INT UNSIGNED  NOT NULL                    COMMENT '투표',
    `nItemIdx`     INT UNSIGNED  NOT NULL                    COMMENT '고른 후보',
    `nMemberIdx`   INT UNSIGNED  NOT NULL                    COMMENT '투표한 사람',
    `dtDate`       DATETIME      NOT NULL,
    PRIMARY KEY (`nPollIdx`, `nMemberIdx`, `nItemIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='게시글 투표 기록';

-- =====================================================================
-- 캘린더
-- =====================================================================

-- 캘린더 일정
CREATE TABLE IF NOT EXISTS `TBL_CALENDAR` (
    `nIdx`        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `nMemberIdx`  INT UNSIGNED  NOT NULL                    COMMENT '작성자',
    `emScope`     ENUM('PERSONAL','DEPT','COMPANY') NOT NULL DEFAULT 'PERSONAL' COMMENT '공개 범위 (개인 / 부서 / 전사)',
    `nDeptIdx`    INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '부서 일정일 때 대상 부서 (등록 당시 작성자 부서)',
    `cTitle`      VARCHAR(100)  NOT NULL                    COMMENT '제목',
    `txMemo`      TEXT          NOT NULL                    COMMENT '메모 (일반 텍스트)',
    `dtStart`     DATETIME      NOT NULL                    COMMENT '시작',
    `dtEnd`       DATETIME      NOT NULL                    COMMENT '종료 (종일 일정은 마지막 날 다음날 00:00 = FullCalendar 방식)',
    `emAllDay`    ENUM('Y','N') NOT NULL DEFAULT 'N'        COMMENT '종일 일정',
    `cColor`      VARCHAR(7)    NOT NULL DEFAULT ''         COMMENT '색상 (#RRGGBB, 빈 값이면 공개 범위 기본색)',
    `emDel`       ENUM('Y','N') NOT NULL DEFAULT 'N'        COMMENT '삭제 여부',
    `dtDate`      DATETIME      NOT NULL                    COMMENT '등록일',
    `dtUpdate`    DATETIME      NULL                        COMMENT '수정일',
    PRIMARY KEY (`nIdx`),
    KEY `idx_range` (`emDel`, `dtStart`, `dtEnd`),
    KEY `idx_scope` (`emScope`, `nDeptIdx`),
    KEY `idx_nMemberIdx` (`nMemberIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='캘린더 일정';

-- =====================================================================
-- 자원 예약
-- =====================================================================

-- 자원 (회의실·공용 장비)
CREATE TABLE IF NOT EXISTS `TBL_RESOURCE` (
    `nIdx`        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `emType`      ENUM('ROOM','EQUIP') NOT NULL DEFAULT 'ROOM' COMMENT '종류 (회의실 / 장비)',
    `cName`       VARCHAR(50)   NOT NULL                    COMMENT '이름',
    `cDesc`       VARCHAR(200)  NOT NULL DEFAULT ''         COMMENT '설명 (위치, 수용 인원 등)',
    `cColor`      VARCHAR(7)    NOT NULL DEFAULT '#3b82f6'  COMMENT '예약 표시 색 (#RRGGBB)',
    `nSort`       INT           NOT NULL DEFAULT 0          COMMENT '정렬 순서',
    `emUse`       ENUM('Y','N') NOT NULL DEFAULT 'Y'        COMMENT '사용 여부 (N = 사용 중지, 예약 화면에서 숨김)',
    `dtDate`      DATETIME      NOT NULL                    COMMENT '등록일',
    PRIMARY KEY (`nIdx`),
    KEY `idx_use` (`emUse`, `emType`, `nSort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='예약 자원';

-- 자원 예약
CREATE TABLE IF NOT EXISTS `TBL_RESOURCE_BOOKING` (
    `nIdx`          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `nResourceIdx`  INT UNSIGNED  NOT NULL                  COMMENT '자원',
    `nMemberIdx`    INT UNSIGNED  NOT NULL                  COMMENT '예약자',
    `cTitle`        VARCHAR(100)  NOT NULL                  COMMENT '용도',
    `dtStart`       DATETIME      NOT NULL                  COMMENT '시작',
    `dtEnd`         DATETIME      NOT NULL                  COMMENT '종료 (이 시각은 포함하지 않음)',
    `emDel`         ENUM('Y','N') NOT NULL DEFAULT 'N'      COMMENT '취소 여부',
    `dtDate`        DATETIME      NOT NULL                  COMMENT '등록일',
    `dtUpdate`      DATETIME      NULL                      COMMENT '수정일',
    PRIMARY KEY (`nIdx`),
    KEY `idx_range` (`nResourceIdx`, `emDel`, `dtStart`, `dtEnd`),
    KEY `idx_nMemberIdx` (`nMemberIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='자원 예약';

-- =====================================================================
-- 업무
-- =====================================================================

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='업무 프로젝트';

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
    -- 대시보드 최근 완료 목록
    KEY `idx_done`    (`dtDone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='업무';

-- 완료 알림 받을 사람
CREATE TABLE IF NOT EXISTS `TBL_TASK_NOTIFY` (
    `nTaskIdx`    INT UNSIGNED NOT NULL,
    `nMemberIdx`  INT UNSIGNED NOT NULL,
    PRIMARY KEY (`nTaskIdx`, `nMemberIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='업무 완료 알림 대상';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='업무 댓글';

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='업무 첨부';

-- =====================================================================
-- 메신저
-- =====================================================================

-- 대화방
CREATE TABLE IF NOT EXISTS `TBL_CHAT_ROOM` (
    `nIdx`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `emType`       ENUM('DIRECT','GROUP') NOT NULL           COMMENT '1:1 / 그룹',
    `cName`        VARCHAR(100)  NOT NULL DEFAULT ''         COMMENT '그룹방 이름 (1:1 은 빈 값 → 상대 이름 표시)',
    `cDirectKey`   VARCHAR(30)   NULL                        COMMENT '1:1 중복 방지 키 (작은번호_큰번호), 그룹은 NULL',
    `nCreateIdx`   INT UNSIGNED  NOT NULL                    COMMENT '만든 사람',
    `nLastMsgIdx`  INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '마지막 메시지 (방 목록 정렬·미리보기)',
    `dtLastMsg`    DATETIME      NULL                        COMMENT '마지막 메시지 시각',
    `dtDate`       DATETIME      NOT NULL,
    PRIMARY KEY (`nIdx`),
    UNIQUE KEY `uk_cDirectKey` (`cDirectKey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='메신저 대화방';

-- 참여자 (+ 읽음 위치)
CREATE TABLE IF NOT EXISTS `TBL_CHAT_MEMBER` (
    `nRoomIdx`     INT UNSIGNED  NOT NULL,
    `nMemberIdx`   INT UNSIGNED  NOT NULL,
    `nLastReadIdx` INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '어디까지 읽었는지 (메시지 번호) → 안 읽은 사람 수 계산',
    `emLeave`      ENUM('Y','N') NOT NULL DEFAULT 'N'        COMMENT '나감 (1:1 은 목록에서 숨김, 새 메시지 오면 다시 보임)',
    `dtJoin`       DATETIME      NOT NULL,
    PRIMARY KEY (`nRoomIdx`, `nMemberIdx`),
    KEY `idx_member` (`nMemberIdx`, `emLeave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='메신저 참여자';

-- 메시지
CREATE TABLE IF NOT EXISTS `TBL_CHAT_MSG` (
    `nIdx`         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `nRoomIdx`     INT UNSIGNED  NOT NULL,
    `nMemberIdx`   INT UNSIGNED  NOT NULL DEFAULT 0          COMMENT '보낸 사람 (0 = 시스템 안내)',
    `emType`       ENUM('TEXT','IMAGE','FILE','SYSTEM') NOT NULL DEFAULT 'TEXT',
    `txContent`    TEXT          NOT NULL                    COMMENT '내용 (일반 텍스트)',
    `cOrgName`     VARCHAR(255)  NOT NULL DEFAULT ''         COMMENT '파일 원본 이름',
    `cSaveName`    VARCHAR(100)  NOT NULL DEFAULT ''         COMMENT '저장 경로 (files/chat/ 기준)',
    `cMime`        VARCHAR(50)   NOT NULL DEFAULT ''         COMMENT '이미지 MIME (미리보기용)',
    `nSize`        INT UNSIGNED  NOT NULL DEFAULT 0,
    `dtDate`       DATETIME      NOT NULL,
    PRIMARY KEY (`nIdx`),
    KEY `idx_room` (`nRoomIdx`, `nIdx`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='메신저 메시지';

-- =====================================================================
-- 초기 데이터
-- 관리자 : admin / admin1234!  ← 첫 로그인 시 비밀번호 변경 화면이 강제로 뜸
-- =====================================================================
INSERT IGNORE INTO `TBL_DEPT` (`nIdx`, `cName`, `nSort`, `dtDate`) VALUES (1, '관리부', 1, NOW());

-- 기본 관리자는 회원이 한 명도 없을 때만 (아이디로 중복을 막으면, 설치 때 아이디를 바꾼 DB 에 다시 실행했을 때
-- 비밀번호가 알려진 admin 계정이 또 생김)
INSERT INTO `TBL_MEMBER` (`cUserId`, `cPass`, `cName`, `nDeptIdx`, `cPosition`, `emLevel`, `dtDate`)
SELECT 'admin', '$2y$10$Ad9hh7gJAHHoOLl9FjyaQOOgDUepMlsDmy3NCnkUUz09obuMVeU2i', '관리자', 1, '', 'ADMIN', NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `TBL_MEMBER`);

INSERT IGNORE INTO `TBL_SETTING` (`cKey`, `txValue`, `dtUpdate`) VALUES
    ('cCompanyName', '인트라넷', NOW()),
    ('cMainColor',   '#007bff', NOW());

-- 기본 게시판 2개 (관리자 > 게시판 관리에서 수정·추가)
INSERT INTO `TBL_BOARD` (`cName`, `cDesc`, `nDeptIdx`, `emWriteLevel`, `emComment`, `nSort`, `dtDate`)
SELECT '공지사항', '회사 공지', 0, 'ADMIN', 'N', 1, NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `TBL_BOARD`);
INSERT INTO `TBL_BOARD` (`cName`, `cDesc`, `nDeptIdx`, `emWriteLevel`, `emComment`, `nSort`, `dtDate`)
SELECT '자유게시판', '', 0, 'ALL', 'Y', 2, NOW() FROM DUAL WHERE (SELECT COUNT(1) FROM `TBL_BOARD`) = 1;

-- =====================================================================
-- 기존 DB 보강 (칸이 없을 때만 추가)
--   예전 버전으로 설치한 DB 에 이 파일을 다시 실행하면 새 칸만 생김
--   MySQL 5.7 에는 ADD COLUMN IF NOT EXISTS 가 없어서 information_schema 로 확인 후 실행
-- =====================================================================

-- 직원 디렉터리 : 담당 업무 · 한 줄 소개 · 프로필 사진
SET @nCnt := (SELECT COUNT(1) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'TBL_MEMBER' AND COLUMN_NAME = 'cDuty');
SET @cSql := IF(@nCnt = 0, 'ALTER TABLE `TBL_MEMBER` ADD COLUMN `cDuty` VARCHAR(200) NOT NULL DEFAULT '''' COMMENT ''담당 업무'' AFTER `cEmail`', 'SELECT 1');
PREPARE stAddCol FROM @cSql; EXECUTE stAddCol; DEALLOCATE PREPARE stAddCol;
SET @nCnt := (SELECT COUNT(1) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'TBL_MEMBER' AND COLUMN_NAME = 'cIntro');
SET @cSql := IF(@nCnt = 0, 'ALTER TABLE `TBL_MEMBER` ADD COLUMN `cIntro` VARCHAR(200) NOT NULL DEFAULT '''' COMMENT ''한 줄 소개'' AFTER `cDuty`', 'SELECT 1');
PREPARE stAddCol FROM @cSql; EXECUTE stAddCol; DEALLOCATE PREPARE stAddCol;
SET @nCnt := (SELECT COUNT(1) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'TBL_MEMBER' AND COLUMN_NAME = 'cPhoto');
SET @cSql := IF(@nCnt = 0, 'ALTER TABLE `TBL_MEMBER` ADD COLUMN `cPhoto` VARCHAR(100) NOT NULL DEFAULT '''' COMMENT ''프로필 사진 파일명 (files/profile)'' AFTER `cIntro`', 'SELECT 1');
PREPARE stAddCol FROM @cSql; EXECUTE stAddCol; DEALLOCATE PREPARE stAddCol;
