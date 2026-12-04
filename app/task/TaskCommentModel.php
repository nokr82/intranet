<?php
namespace App\task;

use App\Model As models;
use Exception;

/**
 * 업무 댓글 (TBL_TASK_COMMENT)
 * 권한 판정은 TaskPolicy 가 한다 (여기서는 저장·조회만)
 */
Class TaskCommentModel extends models
{
    public function __construct()
    {
    }

    /**
     * 업무의 댓글 목록 (오래된 순, 삭제 제외)
     */
    public function getList( int $nTaskIdx ) : Array
    {
        if ($nTaskIdx < 1) {
            return [];
        }

        try {
            $aList = $this->connection()->getAll( "
                SELECT    C.`nIdx`, C.`nMemberIdx`, C.`txContent`, C.`dtDate`,
                          COALESCE( M.`cName`, '' ) AS `cName`, COALESCE( M.`cPosition`, '' ) AS `cPosition`
                FROM      `TBL_TASK_COMMENT` C
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = C.`nMemberIdx`
                WHERE     C.`nTaskIdx` = {$nTaskIdx} AND C.`emDel` = 'N'
                ORDER BY  C.`nIdx`
            " );
        } catch (Exception $e) {
            return [];
        }

        return is_array( $aList ) ? $aList : [];
    }

    /**
     * 댓글 등록 → 새 번호 (실패 0)
     */
    public function insertComment( int $nTaskIdx, int $nMemberIdx, String $cContent ) : int
    {
        $oDB = $this->connection();

        $bResult = $oDB->insert( 'TBL_TASK_COMMENT', [
            'nTaskIdx'   => $nTaskIdx,
            'nMemberIdx' => $nMemberIdx,
            'txContent'  => $cContent,
            'dtDate'     => date( 'Y-m-d H:i:s' ),
        ] );

        return $bResult ? intval( $oDB->getLastNo() ) : 0;
    }

    /**
     * 댓글 하나 (삭제된 것도 돌려줌, 없으면 null)
     */
    public function getComment( int $nIdx ) : ?Array
    {
        if ($nIdx < 1) {
            return null;
        }

        $aRow = $this->connection()->getRow( "
            SELECT `nIdx`, `nTaskIdx`, `nMemberIdx`, `emDel` FROM `TBL_TASK_COMMENT` WHERE `nIdx` = {$nIdx}
        " );

        return is_array( $aRow ) ? $aRow : null;
    }

    /**
     * 댓글 삭제 (논리 삭제)
     */
    public function removeComment( int $nIdx ) : bool
    {
        if ($nIdx < 1) {
            return false;
        }

        return $this->connection()->update( 'TBL_TASK_COMMENT', [
            'param' => [ 'emDel' => 'Y' ],
            'where' => [ 'nIdx' => $nIdx ],
        ] );
    }
}
