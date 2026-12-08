<?php
namespace App\resource;

use App\Model As models;
use Exception;

/**
 * 예약 자원 (TBL_RESOURCE) - 회의실·공용 장비
 * - 빼기 = 사용 중지 (emUse = 'N'), 지난 예약 기록이 참조하므로 완전 삭제는 없음
 */
Class ResourceModel extends models
{
    public static $aTypeName = [
        'ROOM'  => '회의실',
        'EQUIP' => '장비',
    ];

    public function __construct()
    {
    }

    /**
     * 자원 목록 (사용 중 → 회의실 → 장비 → 정렬 순서)
     * bUseOnly : true 면 사용 중인 것만 (예약 화면)
     */
    public function getList( bool $bUseOnly = false ) : Array
    {
        $sWhere = $bUseOnly ? " WHERE `emUse` = 'Y' " : '';

        try {
            return $this->connection()->getAll( "
                SELECT   `nIdx`, `emType`, `cName`, `cDesc`, `cColor`, `nSort`, `emUse`, `dtDate`
                FROM     `TBL_RESOURCE`
                {$sWhere}
                ORDER BY `emUse` = 'N', `emType` = 'EQUIP', `nSort`, `nIdx`
            " );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 자원 하나 (없으면 빈 문자열)
     */
    public function getResource( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection()->getRow( "SELECT * FROM `TBL_RESOURCE` WHERE `nIdx` = {$nIdx}" );
    }

    /**
     * 사용 중인 자원 중에 같은 이름이 있는지 (nExceptIdx 는 제외)
     */
    public function existName( String $cName, int $nExceptIdx ) : bool
    {
        $oDB   = $this->connection();
        $cName = $oDB->escapeString( $cName );

        $aRow = $oDB->getRow( "
            SELECT `nIdx` FROM `TBL_RESOURCE`
            WHERE  `cName` = '{$cName}' AND `emUse` = 'Y' AND `nIdx` <> {$nExceptIdx}
            LIMIT  1
        " );

        return is_array($aRow);
    }

    /**
     * 자원 등록 → 새 번호
     */
    public function insertResource( Array $aParam ) : int
    {
        $oDB = $this->connection();

        $aParam['dtDate'] = date('Y-m-d H:i:s');

        if ($oDB->insert( 'TBL_RESOURCE', $aParam )) {
            return intval( $oDB->getLastNo() );
        }

        return 0;
    }

    /**
     * 자원 수정
     */
    public function updateResource( int $nIdx, Array $aParam ) : bool
    {
        if ($nIdx < 1 || COUNT($aParam) == 0) {
            return false;
        }

        return $this->connection()->update( 'TBL_RESOURCE', [ 'param' => $aParam, 'where' => [ 'nIdx' => $nIdx ] ] );
    }

    /**
     * 앞으로 남은 예약 수 (사용 중인 예약 포함 : 종료가 지금보다 뒤)
     */
    public function countRemainBooking( int $nIdx, String $dtNow ) : int
    {
        $oDB   = $this->connection();
        $dtNow = $oDB->escapeString( $dtNow );

        $aRow = $oDB->getRow( "
            SELECT COUNT(*) As `nCnt` FROM `TBL_RESOURCE_BOOKING`
            WHERE  `nResourceIdx` = {$nIdx} AND `emDel` = 'N' AND `dtEnd` > '{$dtNow}'
        " );

        return is_array($aRow) ? intval($aRow['nCnt']) : 0;
    }

    /**
     * 지금 예약이 걸려 있는 자원 번호 목록 (탭의 "사용 중" 표시)
     */
    public function getInUseIdx( String $dtNow ) : Array
    {
        $oDB   = $this->connection();
        $dtNow = $oDB->escapeString( $dtNow );

        try {
            $aRows = $oDB->getAll( "
                SELECT DISTINCT `nResourceIdx` FROM `TBL_RESOURCE_BOOKING`
                WHERE  `emDel` = 'N' AND `dtStart` <= '{$dtNow}' AND `dtEnd` > '{$dtNow}'
            " );
            return array_map( 'intval', array_column( is_array($aRows) ? $aRows : [], 'nResourceIdx' ) );
        } catch (Exception $e) { }

        return [];
    }

}
