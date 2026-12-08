<?php
namespace App\resource;

use App\Model As models;
use App\resource\ResourcePolicy;
use Exception;

/**
 * 자원 예약 (TBL_RESOURCE_BOOKING)
 *
 * 겹침 방지
 *   등록·수정은 saveLocked() 하나로만 한다.
 *   트랜잭션 안에서 자원 행을 SELECT ... FOR UPDATE 로 잠근 뒤 겹침을 확인하고 저장하므로
 *   같은 자원에 대한 요청은 한 줄로 처리되어 동시에 눌러도 겹치지 않는다.
 *   (수정으로 자원을 바꿀 수 없으므로 한 요청이 잠그는 자원 행은 항상 하나 → 교착 없음)
 */
Class BookingModel extends models
{
    public function __construct()
    {
    }

    /**
     * 자원의 기간 안 예약 (취소 제외, 예약자 이름 포함)
     */
    public function getRange( int $nResourceIdx, String $dtFrom, String $dtTo ) : Array
    {
        $oDB    = $this->connection();
        $dtFrom = $oDB->escapeString( $dtFrom );
        $dtTo   = $oDB->escapeString( $dtTo );

        try {
            return $oDB->getAll( "
                SELECT    B.`nIdx`, B.`nResourceIdx`, B.`nMemberIdx`, B.`cTitle`, B.`dtStart`, B.`dtEnd`, B.`emDel`,
                          M.`cName`, M.`cPosition`
                FROM      `TBL_RESOURCE_BOOKING` B
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = B.`nMemberIdx`
                WHERE     B.`nResourceIdx` = {$nResourceIdx} AND B.`emDel` = 'N'
                  AND     B.`dtStart` < '{$dtTo}' AND B.`dtEnd` > '{$dtFrom}'
                ORDER BY  B.`dtStart`
                LIMIT     2000
            " );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 예약 하나 (취소된 것 포함, 판정은 ResourcePolicy::canEdit) / 없으면 빈 값
     */
    public function getBooking( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection()->getRow( "
            SELECT    B.*, M.`cName`, M.`cPosition`
            FROM      `TBL_RESOURCE_BOOKING` B
            LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = B.`nMemberIdx`
            WHERE     B.`nIdx` = {$nIdx}
        " );
    }

    /**
     * 겹침을 막으며 저장
     *   nIdx = 0 : 등록 (aParam : nResourceIdx, nMemberIdx, cTitle, dtStart, dtEnd)
     *   nIdx > 0 : 수정 (aParam : cTitle, dtStart, dtEnd / 자원은 기존 예약의 것)
     * return : [ 'result' => bool, 'msg' => 오류 문구, 'nIdx' => 예약 번호 ]
     */
    public function saveLocked( int $nIdx, Array $aParam ) : Array
    {
        $oDB = $this->connection();

        // 대상 자원
        if ($nIdx > 0) {
            $aOld = $this->getBooking( $nIdx );
            if (!is_array($aOld)) {
                return [ 'result' => false, 'msg' => '없는 예약입니다.', 'nIdx' => $nIdx ];
            }
            $nResourceIdx = intval( $aOld['nResourceIdx'] );
        }
        else {
            $nResourceIdx = intval( $aParam['nResourceIdx'] ?? 0 );
        }

        $dtStart = (string)$aParam['dtStart'];
        $dtEnd   = (string)$aParam['dtEnd'];
        $aResult = [ 'result' => false, 'msg' => '저장에 실패했습니다.', 'nIdx' => $nIdx ];
        $bDone   = false;

        $oDB->transBegin();

        try {
            // 1) 자원 행 잠금 : 같은 자원 요청은 여기서 차례를 기다림
            $aRes = $oDB->getRow( "SELECT `nIdx`, `emUse` FROM `TBL_RESOURCE` WHERE `nIdx` = {$nResourceIdx} FOR UPDATE" );
            if (!is_array($aRes) || $aRes['emUse'] != 'Y') {
                $aResult['msg'] = '사용할 수 없는 자원입니다.';
                return $aResult;
            }

            // 2) 겹침 후보 (쿼리 오류를 "겹침 없음"으로 보지 않도록 query 결과를 직접 확인)
            $cStart = $oDB->escapeString( $dtStart );
            $cEnd   = $oDB->escapeString( $dtEnd );
            $oStmt  = $oDB->query( "
                SELECT    B.`nIdx`, B.`dtStart`, B.`dtEnd`, B.`cTitle`, B.`emDel`, M.`cName`
                FROM      `TBL_RESOURCE_BOOKING` B
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = B.`nMemberIdx`
                WHERE     B.`nResourceIdx` = {$nResourceIdx} AND B.`emDel` = 'N'
                  AND     B.`dtStart` < '{$cEnd}' AND B.`dtEnd` > '{$cStart}'
            " );
            if ($oStmt === false || $oStmt === true) {
                return $aResult;
            }
            $aCandidate = [];
            while ($aRow = $oStmt->fetch_assoc()) {
                $aCandidate[] = $aRow;
            }
            $oStmt->close();

            $aConflict = ResourcePolicy::findConflict( $aCandidate, $dtStart, $dtEnd, $nIdx );
            if ($aConflict !== null) {
                $aResult['msg'] = ResourcePolicy::conflictMessage( $aConflict );
                return $aResult;
            }

            // 3) 저장
            if ($nIdx > 0) {
                $bOk = $oDB->update( 'TBL_RESOURCE_BOOKING', [
                    'param' => [ 'cTitle' => $aParam['cTitle'], 'dtStart' => $dtStart, 'dtEnd' => $dtEnd, 'dtUpdate' => date('Y-m-d H:i:s') ],
                    'where' => [ 'nIdx' => $nIdx ],
                ] );
            }
            else {
                $bOk = $oDB->insert( 'TBL_RESOURCE_BOOKING', [
                    'nResourceIdx' => $nResourceIdx,
                    'nMemberIdx'   => intval( $aParam['nMemberIdx'] ),
                    'cTitle'       => $aParam['cTitle'],
                    'dtStart'      => $dtStart,
                    'dtEnd'        => $dtEnd,
                    'emDel'        => 'N',
                    'dtDate'       => date('Y-m-d H:i:s'),
                ] );
                if ($bOk) {
                    $nIdx = intval( $oDB->getLastNo() );
                }
            }

            if (!$bOk) {
                return $aResult;
            }

            $oDB->transCommit();
            $bDone = true;

            return [ 'result' => true, 'msg' => '', 'nIdx' => $nIdx ];
        } catch (Exception $e) {
            error_log( '[ERROR] '.__FILE__.'::'.__LINE__.'  -  '.$e->getMessage() );
            return $aResult;
        } finally {
            // 커밋하지 못한 모든 경우 (오류·겹침·예외) 되돌리고 잠금 해제
            if (!$bDone) {
                $oDB->transRollback();
            }
        }
    }

    /**
     * 예약 취소 (표시만)
     */
    public function cancel( int $nIdx ) : bool
    {
        if ($nIdx < 1) {
            return false;
        }

        return $this->connection()->update( 'TBL_RESOURCE_BOOKING', [
            'param' => [ 'emDel' => 'Y', 'dtUpdate' => date('Y-m-d H:i:s') ],
            'where' => [ 'nIdx' => $nIdx ],
        ] );
    }

    /**
     * 지금 종료 : 종료만 앞당김 (줄어드는 것이라 겹침 검사 불필요)
     */
    public function endNow( int $nIdx, String $dtEnd ) : bool
    {
        if ($nIdx < 1) {
            return false;
        }

        return $this->connection()->update( 'TBL_RESOURCE_BOOKING', [
            'param' => [ 'dtEnd' => $dtEnd, 'dtUpdate' => date('Y-m-d H:i:s') ],
            'where' => [ 'nIdx' => $nIdx ],
        ] );
    }

}
