<?php
namespace App\resource;

use App\Model As models;
use Exception;

/**
 * 예약 자원 (TBL_RESOURCE) - 회의실·공용 장비
 * - 잠시 빼기 = 사용 중지 (emUse = 'N', 다시 켤 수 있음) / 완전히 빼기 = 삭제 (되돌릴 수 없음)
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
     * 사용 중지 (남은 예약이 없을 때만)
     * aParam : 함께 저장할 값 (emType, cName, cDesc, cColor, nSort)
     * return : [ 'result' => bool, 'msg' => 오류 문구 ]
     */
    public function disableLocked( int $nIdx, Array $aParam, String $dtNow ) : Array
    {
        return $this->applyIfNoRemain( $nIdx, $dtNow, '사용 중지', function ( $oDB ) use ( $nIdx, $aParam ) {
            return $oDB->update( 'TBL_RESOURCE', [ 'param' => $aParam + [ 'emUse' => 'N' ], 'where' => [ 'nIdx' => $nIdx ] ] );
        } );
    }

    /**
     * 자원 삭제 (남은 예약이 없을 때만)
     * - 자원 행만 지움 : 지난 예약 기록(TBL_RESOURCE_BOOKING)은 DB 에 남지만 화면에는 더 이상 나오지 않음
     * return : [ 'result' => bool, 'msg' => 오류 문구 ]
     */
    public function deleteLocked( int $nIdx, String $dtNow ) : Array
    {
        return $this->applyIfNoRemain( $nIdx, $dtNow, '삭제', function ( $oDB ) use ( $nIdx ) {
            return $oDB->remove( 'TBL_RESOURCE', [ 'where' => [ 'nIdx' => $nIdx ] ] );
        } );
    }

    /**
     * 남은 예약(사용 중 포함)이 없을 때만 fnApply 실행
     * - BookingModel::saveLocked 와 같은 자원 행 잠금 안에서 "남은 예약 확인 → 반영" 을 하므로
     *   확인 직후 들어온 예약이 중지·삭제된 자원에 남는 일이 없음
     * - 남은 예약 수 조회가 실패하면 반영하지 않음
     * cAction : 안내 문구에 넣을 말 (사용 중지 / 삭제)
     */
    private function applyIfNoRemain( int $nIdx, String $dtNow, String $cAction, callable $fnApply ) : Array
    {
        $oDB     = $this->connection();
        $aResult = [ 'result' => false, 'msg' => $cAction.'에 실패했습니다.' ];
        $bDone   = false;

        $oDB->transBegin();

        try {
            $aRes = $oDB->getRow( "SELECT `nIdx` FROM `TBL_RESOURCE` WHERE `nIdx` = {$nIdx} FOR UPDATE" );
            if (!is_array($aRes)) {
                $aResult['msg'] = '없는 자원입니다.';
                return $aResult;
            }

            $cNow = $oDB->escapeString( $dtNow );
            $aCnt = $oDB->getRow( "
                SELECT COUNT(*) As `nCnt` FROM `TBL_RESOURCE_BOOKING`
                WHERE  `nResourceIdx` = {$nIdx} AND `emDel` = 'N' AND `dtEnd` > '{$cNow}'
            " );
            if (!is_array($aCnt)) {
                return $aResult;
            }
            if (intval($aCnt['nCnt']) > 0) {
                $aResult['msg'] = '남은 예약 '.intval($aCnt['nCnt']).'건이 있어 '.$cAction.'할 수 없습니다. 자원 예약 화면에서 먼저 취소해 주세요.';
                return $aResult;
            }

            if (!$fnApply( $oDB )) {
                return $aResult;
            }

            $oDB->transCommit();
            $bDone = true;

            return [ 'result' => true, 'msg' => '' ];
        } catch (Exception $e) {
            error_log( '[ERROR] '.__FILE__.'::'.__LINE__.'  -  '.$e->getMessage() );
            return $aResult;
        } finally {
            if (!$bDone) {
                $oDB->transRollback();
            }
        }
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
