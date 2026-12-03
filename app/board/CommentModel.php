<?php
namespace App\board;

use App\Model As models;
use Exception;

/**
 * 댓글 (TBL_BOARD_COMMENT)
 */
Class CommentModel extends models
{
    public function __construct()
    {
    }

    /**
     * 글의 댓글 목록 (오래된 순)
     */
    public function getList( int $nPostIdx ) : Array
    {
        try {
            return $this->connection()->getAll( "
                SELECT    C.`nIdx`, C.`nMemberIdx`, C.`txContent`, C.`dtDate`, M.`cName`, M.`cPosition`
                FROM      `TBL_BOARD_COMMENT` C
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = C.`nMemberIdx`
                WHERE     C.`nPostIdx` = {$nPostIdx} AND C.`emDel` = 'N'
                ORDER BY  C.`nIdx`
            " );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 댓글 하나
     */
    public function getComment( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection()->getRow( "
            SELECT `nIdx`, `nPostIdx`, `nMemberIdx`, `emDel` FROM `TBL_BOARD_COMMENT` WHERE `nIdx` = {$nIdx}
        " );
    }

    /**
     * 댓글 등록
     */
    public function insertComment( int $nPostIdx, int $nMemberIdx, String $cContent ) : bool
    {
        $bResult = $this->connection()->insert( 'TBL_BOARD_COMMENT', [
            'nPostIdx'   => $nPostIdx,
            'nMemberIdx' => $nMemberIdx,
            'txContent'  => $cContent,
            'dtDate'     => date('Y-m-d H:i:s'),
        ] );

        if ($bResult) {
            $this->recount( $nPostIdx );
        }

        return $bResult;
    }

    /**
     * 댓글 삭제 (표시만)
     */
    public function deleteComment( int $nIdx, int $nPostIdx ) : bool
    {
        $bResult = $this->connection()->update( 'TBL_BOARD_COMMENT', [ 'param' => [ 'emDel' => 'Y' ], 'where' => [ 'nIdx' => $nIdx ] ] );

        if ($bResult) {
            $this->recount( $nPostIdx );
        }

        return $bResult;
    }

    /**
     * 글의 댓글 수 다시 세기 (목록에 [3] 처럼 표시)
     */
    protected function recount( int $nPostIdx ) : void
    {
        $this->connection()->query( "
            UPDATE `TBL_BOARD_POST`
            SET `nCommentCnt` = (SELECT COUNT(1) FROM `TBL_BOARD_COMMENT` WHERE `nPostIdx` = {$nPostIdx} AND `emDel` = 'N')
            WHERE `nIdx` = {$nPostIdx}
        " );
    }

}
