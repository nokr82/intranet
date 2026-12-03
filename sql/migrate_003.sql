-- =====================================================================
-- 3단계 : 게시판 (게시판 · 글 · 첨부 · 댓글)
-- 기존 DB 에만 실행 (새로 설치하면 schema.sql 에 포함됨)
-- 실행 : docker exec -i intranet-db mariadb -uroot -p비밀번호 intranet < sql/migrate_003.sql
-- =====================================================================
SET NAMES utf8mb4;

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

-- 기본 게시판 2개 (관리자 > 게시판 관리에서 수정·추가)
INSERT INTO `TBL_BOARD` (`cName`, `cDesc`, `nDeptIdx`, `emWriteLevel`, `emComment`, `nSort`, `dtDate`)
SELECT '공지사항', '회사 공지', 0, 'ADMIN', 'N', 1, NOW() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `TBL_BOARD`);
INSERT INTO `TBL_BOARD` (`cName`, `cDesc`, `nDeptIdx`, `emWriteLevel`, `emComment`, `nSort`, `dtDate`)
SELECT '자유게시판', '', 0, 'ALL', 'Y', 2, NOW() FROM DUAL WHERE (SELECT COUNT(1) FROM `TBL_BOARD`) = 1;
