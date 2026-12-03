-- =====================================================================
-- 인트라넷 DB 스키마 (회원·부서·회사 설정)
-- MySQL 5.7+ / MariaDB 10.3+ , utf8mb4
-- 명명 규칙 : 테이블 TBL_ , 컬럼 접두어 n(정수) c(문자) tx(긴글) em(enum) dt(일시)
-- =====================================================================

-- 한글 깨짐 방지 : mysql 콘솔로 실행할 때 접속 문자셋을 utf8mb4 로 맞춤
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `intranet` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `intranet`;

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

-- ---------------------------------------------------------------------
-- 초기 데이터
-- 관리자 : admin / admin1234!  ← 첫 로그인 시 비밀번호 변경 화면이 강제로 뜸
-- ---------------------------------------------------------------------
INSERT IGNORE INTO `TBL_DEPT` (`nIdx`, `cName`, `nSort`, `dtDate`) VALUES (1, '관리부', 1, NOW());

INSERT IGNORE INTO `TBL_MEMBER` (`cUserId`, `cPass`, `cName`, `nDeptIdx`, `cPosition`, `emLevel`, `dtDate`)
VALUES ('admin', '$2y$10$Ad9hh7gJAHHoOLl9FjyaQOOgDUepMlsDmy3NCnkUUz09obuMVeU2i', '관리자', 1, '', 'ADMIN', NOW());

INSERT IGNORE INTO `TBL_SETTING` (`cKey`, `txValue`, `dtUpdate`) VALUES
    ('cCompanyName', '인트라넷', NOW()),
    ('cMainColor',   '#007bff', NOW());
