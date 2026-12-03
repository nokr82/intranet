<?php
namespace App\install;

use App\Model As models;
use App\func\CommonClass;

/**
 * 설치 마법사용 DB 작업 (config/db.php 가 만들어진 뒤에만 사용)
 */
Class InstallModel extends models
{
    public function __construct()
    {
    }

    /**
     * 이미 사용 중인 DB 인지 (한 번이라도 로그인한 회원이 있으면 기존 데이터로 판단)
     * - 초기 데이터의 admin 은 로그인 기록이 없으므로 새 설치와 구분됨
     */
    public function hasUsedData() : bool
    {
        $aRow = $this->connection()->getRow( "SELECT COUNT(1) As `nCnt` FROM `TBL_MEMBER` WHERE `dtLastLogin` IS NOT NULL" );

        return is_array($aRow) && intval($aRow['nCnt']) > 0;
    }

    /**
     * 관리자 계정 만들기
     * - 초기 데이터의 admin(로그인 기록 없음)이 있으면 그 행을 입력한 값으로 바꿈
     * - 없으면 새로 등록
     * return : 오류 문구 (성공이면 빈 문자열)
     */
    public function setupAdmin( String $cUserId, String $cName, String $cPass ) : String
    {
        $oDB     = $this->connection();
        $oCommon = new CommonClass();
        $cHash   = $oCommon->makeUserPass( $cPass );

        $aSeed = $oDB->getRow( "SELECT `nIdx` FROM `TBL_MEMBER` WHERE `cUserId` = 'admin' AND `dtLastLogin` IS NULL LIMIT 1" );

        // 고른 아이디를 이미 다른 회원이 쓰는지 (초기 admin 행 자신은 제외)
        $cIdEsc   = $oDB->escapeString( $cUserId );
        $nSeedIdx = is_array($aSeed) ? intval($aSeed['nIdx']) : 0;
        $aDup     = $oDB->getRow( "SELECT `nIdx` FROM `TBL_MEMBER` WHERE `cUserId` = '{$cIdEsc}' AND `nIdx` <> {$nSeedIdx}" );

        if (is_array($aDup)) {
            return '이미 있는 아이디입니다.';
        }

        $aParam = [
            'cUserId'      => $cUserId,
            'cName'        => $cName,
            'cPass'        => $cHash,
            'emLevel'      => 'ADMIN',
            'emUse'        => 'Y',
            'emPassChange' => 'N',      // 설치하면서 직접 정한 비밀번호라 변경 강제 안 함
            'nLoginFail'   => 0,
        ];

        if ($nSeedIdx > 0) {
            $bOk = $oDB->update( 'TBL_MEMBER', [ 'param' => $aParam, 'where' => [ 'nIdx' => $nSeedIdx ] ] );
        }
        else {
            $aDept = $oDB->getRow( "SELECT `nIdx` FROM `TBL_DEPT` ORDER BY `nSort`, `nIdx` LIMIT 1" );
            $bOk   = $oDB->insert( 'TBL_MEMBER', $aParam + [
                'nDeptIdx' => is_array($aDept) ? intval($aDept['nIdx']) : 0,
                'dtDate'   => date('Y-m-d H:i:s'),
            ] );
        }

        return $bOk ? '' : '관리자 계정 저장에 실패했습니다.';
    }

}
