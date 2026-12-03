<?php
namespace App\admin;

use App\Model As models;
use Exception;

/**
 * 부서 (TBL_DEPT)
 */
Class DeptModel extends models
{
    public function __construct()
    {
    }

    /**
     * 부서 목록 (+ 사용 중인 소속 인원 수)
     * bUseOnly : true 면 사용 중인 부서만 (회원 등록 화면의 선택 목록용)
     */
    public function getList( bool $bUseOnly = false ) : Array
    {
        $sWhere = $bUseOnly ? " WHERE D.`emUse` = 'Y' " : '';

        $sQuery = "
            SELECT    D.`nIdx`, D.`cName`, D.`nSort`, D.`emUse`, D.`dtDate`,
                      COUNT(M.`nIdx`) As `nMemberCnt`
            FROM      `TBL_DEPT` D
            LEFT JOIN `TBL_MEMBER` M ON M.`nDeptIdx` = D.`nIdx` AND M.`emUse` = 'Y'
            {$sWhere}
            GROUP BY  D.`nIdx`
            ORDER BY  D.`emUse` = 'N', D.`nSort`, D.`nIdx`
        ";

        try {
            return $this->connection('slave')->getAll( $sQuery );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 부서 하나
     */
    public function getDept( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection('slave')->getRow( "SELECT `nIdx`, `cName`, `nSort`, `emUse` FROM `TBL_DEPT` WHERE `nIdx` = {$nIdx}" );
    }

    /**
     * 사용 중인 부서인지 (회원 등록·수정 시 확인)
     */
    public function isUseDept( int $nIdx ) : bool
    {
        $aDept = $this->getDept( $nIdx );

        return is_array($aDept) && $aDept['emUse'] == 'Y';
    }

    /**
     * 사용 중인 소속 인원 수
     */
    public function countMember( int $nIdx ) : int
    {
        return intval( $this->connection('master')->getCount( 'TBL_MEMBER', [ 'where' => [ 'nDeptIdx' => $nIdx, 'emUse' => 'Y' ] ] ) );
    }

    /**
     * 부서명 중복 확인 (nExceptIdx 부서는 제외)
     */
    public function existName( String $cName, int $nExceptIdx = 0 ) : bool
    {
        $oDB   = $this->connection('master');
        $cName = $oDB->escapeString( $cName );

        $sData = $oDB->getRow( "SELECT COUNT(1) As `nCnt` FROM `TBL_DEPT` WHERE `cName` = '{$cName}' AND `nIdx` <> {$nExceptIdx}" );

        return is_array($sData) && intval($sData['nCnt']) > 0;
    }

    /**
     * 부서 등록
     */
    public function insertDept( String $cName, int $nSort ) : bool
    {
        return $this->connection('master')->insert( 'TBL_DEPT', [
            'cName'  => $cName,
            'nSort'  => $nSort,
            'emUse'  => 'Y',
            'dtDate' => date('Y-m-d H:i:s'),
        ] );
    }

    /**
     * 부서 수정
     */
    public function updateDept( int $nIdx, Array $aParam ) : bool
    {
        if ($nIdx < 1 || COUNT($aParam) == 0) {
            return false;
        }

        return $this->connection('master')->update( 'TBL_DEPT', [ 'param' => $aParam, 'where' => [ 'nIdx' => $nIdx ] ] );
    }

}
