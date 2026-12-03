-- =====================================================================
-- 4단계 : 캘린더
-- 기존 DB 에만 실행 (새로 설치하면 schema.sql 에 포함됨)
-- 실행 : docker exec -i intranet-db mariadb -uroot -p비밀번호 intranet < sql/migrate_004.sql
-- =====================================================================
SET NAMES utf8mb4;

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
