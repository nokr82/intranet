<?php
namespace App\member;

use App\Model As models;
use App\func\CommonClass;
use Exception;

/**
 * 회원 (TBL_MEMBER)
 */
Class MemberModel extends models
{
    public function __construct()
    {
    }

    /**
     * 회원 정보 (비밀번호 제외)
     */
    public function getMember( int $nIdx )
    {
        $aResult = '';

        if ($nIdx > 0) {
            $sQuery = "
                SELECT  M.`nIdx`, M.`cUserId`, M.`cName`, M.`nDeptIdx`, M.`cPosition`, M.`cPhone`, M.`cEmail`,
                        M.`cDuty`, M.`cIntro`, M.`cPhoto`,
                        M.`emLevel`, M.`emUse`, M.`emPassChange`, M.`dtLastLogin`, M.`dtDate`,
                        D.`cName` As `cDeptName`
                FROM    `TBL_MEMBER` M
                LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = M.`nDeptIdx`
                WHERE   M.`nIdx` = {$nIdx}
            ";
            try {
                $aResult = $this->connection()->getRow( $sQuery );
            } catch (Exception $e) { }
        }

        return $aResult;
    }

    /**
     * 로그인 처리
     * return : [ 'result' => bool, 'msg' => 메시지, 'nUserNo' => 회원번호 ]
     */
    public function login( String $cUserId, String $cPass ) : Array
    {
        $aConf   = CommonClass::getConfig('site');
        $aResult = [ 'result' => false, 'msg' => '아이디 또는 비밀번호가 올바르지 않습니다.', 'nUserNo' => 0 ];

        $oDB     = $this->connection();
        $cUserId = $oDB->escapeString( $cUserId );

        $aMember = $oDB->getRow( "SELECT `nIdx`, `cPass`, `emUse`, `nLoginFail`, `dtLoginFail` FROM `TBL_MEMBER` WHERE `cUserId` = '{$cUserId}'" );

        // 없는 아이디도 같은 메시지 (아이디 존재 여부 노출 방지)
        if (!is_array($aMember)) {
            return $aResult;
        }

        // 연속 실패 잠금 확인
        if (intval($aMember['nLoginFail']) >= $aConf['nLoginFailMax'] && $aMember['dtLoginFail'] != ''
            && strtotime($aMember['dtLoginFail']) > time() - $aConf['nLoginLockMin'] * 60) {
            $aResult['msg'] = '로그인 '.$aConf['nLoginFailMax'].'회 실패로 '.$aConf['nLoginLockMin'].'분간 잠겼습니다.';
            return $aResult;
        }

        $oCommon = new CommonClass();

        if (!$oCommon->verifyPass( $cPass, $aMember['cPass'] )) {
            // 잠금 시간이 지났으면 1부터 다시 셈
            $nFail = (intval($aMember['nLoginFail']) >= $aConf['nLoginFailMax']) ? 1 : intval($aMember['nLoginFail']) + 1;
            $oDB->update( 'TBL_MEMBER', [ 'param' => [ 'nLoginFail' => $nFail, 'dtLoginFail' => date('Y-m-d H:i:s') ], 'where' => [ 'nIdx' => $aMember['nIdx'] ] ] );
            return $aResult;
        }

        if ($aMember['emUse'] != 'Y') {
            $aResult['msg'] = '사용이 중지된 계정입니다. 관리자에게 문의하세요.';
            return $aResult;
        }

        // 성공 : 실패 횟수 초기화
        $oDB->update( 'TBL_MEMBER', [ 'param' => [ 'nLoginFail' => 0, 'dtLastLogin' => date('Y-m-d H:i:s') ], 'where' => [ 'nIdx' => $aMember['nIdx'] ] ] );

        return [ 'result' => true, 'msg' => '', 'nUserNo' => intval($aMember['nIdx']) ];
    }

    /**
     * 회원 목록 (관리자 > 사용자 관리)
     * nPage    : 현재 페이지 번호
     * nDeptIdx : 부서 필터 (0 = 전체)
     * cUse     : 사용 여부 필터 (Y / N / '' = 전체)
     * sKeyword : 이름·아이디 검색어
     */
    public function getList( $aData ) : Array
    {
        $aResult = [
            'nPage'       => 1,
            'nLimit'      => 20,
            'nTotalCount' => 0,
            'nTotalPage'  => 1,
            'nDeptIdx'    => 0,
            'cUse'        => '',
            'sKeyword'    => '',
            'rows'        => []
        ];

        $aResult['nPage']    = $nPage    = isset( $aData['nPage'] ) && intval( $aData['nPage'] ) > 0 ? intval( $aData['nPage'] ) : 1;
        $nLimit              = $aResult['nLimit'];
        $aResult['nDeptIdx'] = $nDeptIdx = isset( $aData['nDeptIdx'] ) ? intval( $aData['nDeptIdx'] ) : 0;
        $aResult['cUse']     = $cUse     = isset( $aData['cUse'] ) && in_array( $aData['cUse'], [ 'Y', 'N' ], true ) ? $aData['cUse'] : '';
        $aResult['sKeyword'] = $sKeyword = isset( $aData['sKeyword'] ) && is_string( $aData['sKeyword'] ) ? trim( strip_tags( $aData['sKeyword'] ) ) : '';

        $oDB = $this->connection();

        $sWhere = '';
        if ($nDeptIdx > 0) { $sWhere .= " AND M.`nDeptIdx` = {$nDeptIdx} "; }
        if ($cUse != '')   { $sWhere .= " AND M.`emUse` = '{$cUse}' "; }

        if ($sKeyword != '') {
            // LIKE 특수문자(% _)도 글자 그대로 검색되도록 처리
            $sLike = $oDB->escapeString( addcslashes( $sKeyword, '%_' ) );
            $sWhere .= " AND ( M.`cName` LIKE '%{$sLike}%' OR M.`cUserId` LIKE '%{$sLike}%' ) ";
        }

        $sData = $oDB->getRow( "SELECT COUNT(1) As `nCnt` FROM `TBL_MEMBER` M WHERE 1=1 {$sWhere}" );

        if (!is_array($sData) || intval($sData['nCnt']) == 0) {
            return $aResult;
        }

        $aResult['nTotalCount'] = $nTotalCount = intval( $sData['nCnt'] );
        $aResult['nTotalPage']  = $nTotalPage  = max( 1, (int)ceil( $nTotalCount / $nLimit ) );

        if ($nPage > $nTotalPage) {
            $aResult['nPage'] = $nPage = $nTotalPage;
        }
        $nStart = ($nPage - 1) * $nLimit;

        $sQuery = "
            SELECT    M.`nIdx`, M.`cUserId`, M.`cName`, M.`cPosition`, M.`cPhone`, M.`cEmail`,
                      M.`emLevel`, M.`emUse`, M.`emPassChange`, M.`dtLastLogin`, M.`dtDate`,
                      D.`cName` As `cDeptName`
            FROM      `TBL_MEMBER` M
            LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = M.`nDeptIdx`
            WHERE     1=1 {$sWhere}
            ORDER BY  M.`emUse` = 'N', D.`nSort`, M.`cName`
            LIMIT     {$nStart}, {$nLimit}
        ";

        try {
            $aResult['rows'] = $oDB->getAll( $sQuery );
        } catch (Exception $e) { }

        return $aResult;
    }

    /**
     * 아이디 중복 확인
     */
    public function existUserId( String $cUserId ) : bool
    {
        return $this->connection()->getCount( 'TBL_MEMBER', [ 'where' => [ 'cUserId' => $cUserId ] ] ) > 0;
    }

    /**
     * 회원 등록 → 새 회원번호 (실패 0)
     */
    public function insertMember( Array $aData ) : int
    {
        $oDB = $this->connection();

        if ($oDB->insert( 'TBL_MEMBER', $aData )) {
            return intval( $oDB->getLastNo() );
        }

        return 0;
    }

    /**
     * 회원 수정
     */
    public function updateMember( int $nIdx, Array $aParam ) : bool
    {
        if ($nIdx < 1 || COUNT($aParam) == 0) {
            return false;
        }

        return $this->connection()->update( 'TBL_MEMBER', [ 'param' => $aParam, 'where' => [ 'nIdx' => $nIdx ] ] );
    }

    /**
     * 사용 중(emUse=Y)인 직원의 아이디 목록 (메일 계정 일괄 생성용)
     */
    public function getActiveUserIds() : array
    {
        $aResult = [];

        try {
            $oData = $this->connection()->getAll( "SELECT `cUserId` FROM `TBL_MEMBER` WHERE `emUse` = 'Y' ORDER BY `nIdx`" );

            foreach ($oData As $aRow) {
                $aResult[] = (string)$aRow['cUserId'];
            }
        } catch (Exception $e) { }

        return $aResult;
    }
    /**
     * 사용 중인 관리자 수 (nExceptIdx 회원은 제외하고 셈)
     * - 마지막 관리자를 일반으로 바꾸거나 중지하는 것을 막을 때 사용
     */
    public function countActiveAdmin( int $nExceptIdx = 0 ) : int
    {
        $sData = $this->connection()->getRow( "
            SELECT COUNT(1) As `nCnt` FROM `TBL_MEMBER`
            WHERE `emLevel` = 'ADMIN' AND `emUse` = 'Y' AND `nIdx` <> {$nExceptIdx}
        " );

        return is_array($sData) ? intval($sData['nCnt']) : 0;
    }

    /**
     * 비밀번호 해시 (현재 비밀번호 확인용)
     */
    public function getPassHash( int $nIdx ) : String
    {
        $sData = $this->connection()->getRow( "SELECT `cPass` FROM `TBL_MEMBER` WHERE `nIdx` = {$nIdx}" );

        return is_array($sData) ? $sData['cPass'] : '';
    }

    /**
     * 비밀번호 저장
     * emPassChange : Y = 다음 로그인 때 변경 강제 (임시 비밀번호), N = 본인이 변경 완료
     */
    public function setPassword( int $nIdx, String $cPass, String $emPassChange ) : bool
    {
        $oCommon = new CommonClass();

        return $this->updateMember( $nIdx, [
            'cPass'        => $oCommon->makeUserPass( $cPass ),
            'emPassChange' => $emPassChange == 'Y' ? 'Y' : 'N',
            'nLoginFail'   => 0,                    // 초기화 시 잠금도 해제
        ] );
    }

}
