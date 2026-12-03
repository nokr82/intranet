-- =====================================================================
-- 2단계 : 사용자 관리 · 비밀번호 변경
-- 1단계 schema.sql 로 이미 설치한 DB 에만 실행 (새로 설치하면 schema.sql 에 포함됨)
-- 실행 : docker exec -i intranet-db mariadb -uroot -p비밀번호 intranet < sql/migrate_002.sql
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE `TBL_MEMBER`
    ADD COLUMN `cPhone`       VARCHAR(20)   NOT NULL DEFAULT ''  COMMENT '연락처'                       AFTER `cPosition`,
    ADD COLUMN `cEmail`       VARCHAR(100)  NOT NULL DEFAULT ''  COMMENT '이메일'                       AFTER `cPhone`,
    ADD COLUMN `emPassChange` ENUM('Y','N') NOT NULL DEFAULT 'Y' COMMENT '비밀번호 변경 필요 (임시 비밀번호)' AFTER `emUse`;

-- 초기 관리자(admin1234!)도 다음 로그인 때 비밀번호 변경 강제
UPDATE `TBL_MEMBER` SET `emPassChange` = 'Y' WHERE `cUserId` = 'admin';
