<?php
namespace App\task;

use App\Model As models;
use Exception;

/**
 * 업무 첨부 (TBL_TASK_FILE)
 * 저장 위치 : files/task/YYYYMM/32자리.dat  (권한 판정은 TaskPolicy / 컨트롤러가 한다)
 */
Class TaskFileModel extends models
{
    public function __construct()
    {
    }

    /**
     * 업무의 첨부 목록
     */
    public function getList( int $nTaskIdx ) : Array
    {
        if ($nTaskIdx < 1) {
            return [];
        }

        try {
            $aList = $this->connection()->getAll( "
                SELECT `nIdx`, `nTaskIdx`, `nMemberIdx`, `cOrgName`, `nSize`, `nDown`, `dtDate`
                FROM   `TBL_TASK_FILE`
                WHERE  `nTaskIdx` = {$nTaskIdx}
                ORDER BY `nIdx`
            " );
        } catch (Exception $e) {
            return [];
        }

        return is_array( $aList ) ? $aList : [];
    }

    /**
     * 첨부 하나 (없으면 null) — 소속 업무 번호 nTaskIdx 포함
     */
    public function getFile( int $nIdx ) : ?Array
    {
        if ($nIdx < 1) {
            return null;
        }

        $aRow = $this->connection()->getRow( "
            SELECT `nIdx`, `nTaskIdx`, `nMemberIdx`, `cOrgName`, `cSaveName`, `nSize`, `nDown`
            FROM   `TBL_TASK_FILE`
            WHERE  `nIdx` = {$nIdx}
        " );

        return is_array( $aRow ) ? $aRow : null;
    }

    /**
     * 첨부 등록 → 새 번호 (실패 0)
     */
    public function insertFile( int $nTaskIdx, int $nMemberIdx, String $cOrgName, String $cSaveName, int $nSize ) : int
    {
        $oDB = $this->connection();

        $bResult = $oDB->insert( 'TBL_TASK_FILE', [
            'nTaskIdx'   => $nTaskIdx,
            'nMemberIdx' => $nMemberIdx,
            'cOrgName'   => $cOrgName,
            'cSaveName'  => $cSaveName,
            'nSize'      => $nSize,
            'dtDate'     => date( 'Y-m-d H:i:s' ),
        ] );

        return $bResult ? intval( $oDB->getLastNo() ) : 0;
    }

    /**
     * 업무의 첨부 수
     */
    public function count( int $nTaskIdx ) : int
    {
        if ($nTaskIdx < 1) {
            return 0;
        }

        $aRow = $this->connection()->getRow( "SELECT COUNT(*) AS `nCnt` FROM `TBL_TASK_FILE` WHERE `nTaskIdx` = {$nTaskIdx}" );

        return is_array( $aRow ) ? intval( $aRow['nCnt'] ) : 0;
    }

    /**
     * 첨부 삭제 : DB 행 삭제 후 실제 파일도 지움
     */
    public function removeFile( int $nIdx ) : bool
    {
        $aFile = $this->getFile( $nIdx );
        if ($aFile === null) {
            return false;
        }

        $bResult = $this->connection()->remove( 'TBL_TASK_FILE', [ 'where' => [ 'nIdx' => $nIdx ] ] );
        if (!$bResult) {
            return false;
        }

        // 저장 경로 형식이 맞을 때만 파일 삭제 (../ 조작 차단)
        if (preg_match( '#^\d{6}/[a-f0-9]{32}\.dat$#', $aFile['cSaveName'] )) {
            $cPath = __DIR__.'/../../files/task/'.$aFile['cSaveName'];
            if (is_file( $cPath )) {
                @unlink( $cPath );
            }
        }

        return true;
    }

    /**
     * 다운로드 수 +1
     */
    public function addDown( int $nIdx ) : void
    {
        if ($nIdx < 1) {
            return;
        }

        $this->connection()->query( "UPDATE `TBL_TASK_FILE` SET `nDown` = `nDown` + 1 WHERE `nIdx` = {$nIdx}" );
    }
}
