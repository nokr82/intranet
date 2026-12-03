<?php
namespace App\board;

use App\Model As models;

/**
 * 게시글 좋아요 (TBL_BOARD_LIKE)
 * - 기본키 (nPostIdx, nMemberIdx) → 한 사람이 같은 글에 두 번 누를 수 없음
 */
Class LikeModel extends models
{
    public function __construct()
    {
    }

    /**
     * 좋아요 수 + 내가 눌렀는지
     */
    public function getInfo( int $nPostIdx, int $nMemberIdx ) : Array
    {
        $aRow = $this->connection()->getRow( "
            SELECT COUNT(1) As `nCnt`, SUM( `nMemberIdx` = {$nMemberIdx} ) As `nMine`
            FROM   `TBL_BOARD_LIKE`
            WHERE  `nPostIdx` = {$nPostIdx}
        " );

        return [
            'nCnt'   => is_array($aRow) ? intval($aRow['nCnt']) : 0,
            'bLiked' => is_array($aRow) && intval($aRow['nMine']) > 0,
        ];
    }

    /**
     * 좋아요 누르기 / 취소 → 바뀐 상태
     */
    public function toggle( int $nPostIdx, int $nMemberIdx ) : Array
    {
        $oDB = $this->connection();

        $aNow = $this->getInfo( $nPostIdx, $nMemberIdx );

        if ($aNow['bLiked']) {
            $oDB->query( "DELETE FROM `TBL_BOARD_LIKE` WHERE `nPostIdx` = {$nPostIdx} AND `nMemberIdx` = {$nMemberIdx}" );
        }
        else {
            // 두 번 빠르게 눌러도 기본키 중복은 무시
            $oDB->query( "INSERT IGNORE INTO `TBL_BOARD_LIKE` (`nPostIdx`, `nMemberIdx`, `dtDate`) VALUES ({$nPostIdx}, {$nMemberIdx}, '".date('Y-m-d H:i:s')."')" );
        }

        return $this->getInfo( $nPostIdx, $nMemberIdx );
    }

}
