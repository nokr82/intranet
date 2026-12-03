-- =====================================================================
-- 5단계 : 메신저 (1:1 · 그룹, 파일 전송, 읽음 표시)
-- 기존 DB 에만 실행 (새로 설치하면 schema.sql 에 포함됨)
-- 실행 : docker exec -i intranet-db mariadb -uroot -p비밀번호 intranet < sql/migrate_005.sql
-- =====================================================================
SET NAMES utf8mb4;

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
