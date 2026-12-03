<?php
namespace App\board;

use App\Model As models;
use Exception;

/**
 * 게시판 (TBL_BOARD) + 권한 판단
 *
 * 권한 규칙
 *   읽기 : 사용 중인 게시판 + (전체 공개 | 내 부서 게시판 | 관리자)
 *   쓰기 : 읽기 가능 + (글쓰기 권한 ALL | 관리자)
 *   수정·삭제 : 작성자 본인 | 관리자
 */
Class BoardModel extends models
{
    public function __construct()
    {
    }

    /**
     * 게시판 하나
     */
    public function getBoard( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection('slave')->getRow( "
            SELECT B.*, D.`cName` As `cDeptName`
            FROM `TBL_BOARD` B
            LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = B.`nDeptIdx`
            WHERE B.`nIdx` = {$nIdx}
        " );
    }

    /**
     * 전체 게시판 목록 (관리자 > 게시판 관리)
     */
    public function getAllList() : Array
    {
        try {
            return $this->connection('slave')->getAll( "
                SELECT    B.*, D.`cName` As `cDeptName`,
                          (SELECT COUNT(1) FROM `TBL_BOARD_POST` P WHERE P.`nBoardIdx` = B.`nIdx` AND P.`emDel` = 'N') As `nPostCnt`
                FROM      `TBL_BOARD` B
                LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = B.`nDeptIdx`
                ORDER BY  B.`emUse` = 'N', B.`nSort`, B.`nIdx`
            " );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 내가 읽을 수 있는 게시판 목록 (왼쪽 메뉴·대시보드용)
     */
    public function getReadableList( Array $aMember ) : Array
    {
        $sWhere = " B.`emUse` = 'Y' ";

        if ($aMember['emLevel'] != 'ADMIN') {
            $nDeptIdx = intval( $aMember['nDeptIdx'] );
            $sWhere  .= " AND ( B.`nDeptIdx` = 0 OR B.`nDeptIdx` = {$nDeptIdx} ) ";
        }

        try {
            return $this->connection('slave')->getAll( "
                SELECT `nIdx`, `cName`, `nDeptIdx`, `emWriteLevel`
                FROM `TBL_BOARD` B
                WHERE {$sWhere}
                ORDER BY B.`nSort`, B.`nIdx`
            " );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 읽기 권한
     */
    public function canRead( $aBoard, Array $aMember ) : bool
    {
        if (!is_array($aBoard) || $aBoard['emUse'] != 'Y') {
            return false;
        }

        if ($aMember['emLevel'] == 'ADMIN' || intval($aBoard['nDeptIdx']) == 0) {
            return true;
        }

        return intval($aBoard['nDeptIdx']) == intval($aMember['nDeptIdx']);
    }

    /**
     * 쓰기 권한
     */
    public function canWrite( $aBoard, Array $aMember ) : bool
    {
        if (!$this->canRead( $aBoard, $aMember )) {
            return false;
        }

        return $aBoard['emWriteLevel'] == 'ALL' || $aMember['emLevel'] == 'ADMIN';
    }

    /**
     * 게시판 등록
     */
    public function insertBoard( Array $aParam ) : bool
    {
        $aParam['dtDate'] = date('Y-m-d H:i:s');

        return $this->connection('master')->insert( 'TBL_BOARD', $aParam );
    }

    /**
     * 게시판 수정
     */
    public function updateBoard( int $nIdx, Array $aParam ) : bool
    {
        if ($nIdx < 1 || COUNT($aParam) == 0) {
            return false;
        }

        return $this->connection('master')->update( 'TBL_BOARD', [ 'param' => $aParam, 'where' => [ 'nIdx' => $nIdx ] ] );
    }

}
