<?php
namespace App\board;

use App\Model As models;
use Exception;

/**
 * 게시글 (TBL_BOARD_POST) + 첨부 (TBL_BOARD_FILE)
 */
Class PostModel extends models
{
    public function __construct()
    {
    }

    /**
     * 글 목록 (상단 고정글 제외)
     * nPage    : 현재 페이지
     * sKey     : 검색 분류 (title / content / name)
     * sKeyword : 검색어
     */
    public function getList( int $nBoardIdx, Array $aData ) : Array
    {
        $aResult = [
            'nPage'       => 1,
            'nLimit'      => 15,
            'nTotalCount' => 0,
            'nTotalPage'  => 1,
            'sKey'        => 'title',
            'sKeyword'    => '',
            'rows'        => []
        ];

        $aResult['nPage']    = $nPage    = isset( $aData['nPage'] ) && intval( $aData['nPage'] ) > 0 ? intval( $aData['nPage'] ) : 1;
        $nLimit              = $aResult['nLimit'];
        $aResult['sKey']     = $sKey     = isset( $aData['sKey'] ) && in_array( $aData['sKey'], [ 'title', 'content', 'name' ], true ) ? $aData['sKey'] : 'title';
        $aResult['sKeyword'] = $sKeyword = isset( $aData['sKeyword'] ) && is_string( $aData['sKeyword'] ) ? trim( strip_tags( $aData['sKeyword'] ) ) : '';

        $oDB = $this->connection('slave');

        $sWhere = " AND P.`nBoardIdx` = {$nBoardIdx} AND P.`emDel` = 'N' AND P.`emNotice` = 'N' ";

        if ($sKeyword != '') {
            $sLike = $oDB->escapeString( addcslashes( $sKeyword, '%_' ) );

            switch ($sKey) {
                case 'title'   : $sWhere .= " AND P.`cTitle` LIKE '%{$sLike}%' ";    break;
                case 'content' : $sWhere .= " AND P.`txContent` LIKE '%{$sLike}%' "; break;
                case 'name'    : $sWhere .= " AND M.`cName` LIKE '%{$sLike}%' ";     break;
            }
        }

        $sData = $oDB->getRow( "
            SELECT COUNT(1) As `nCnt`
            FROM `TBL_BOARD_POST` P
            LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = P.`nMemberIdx`
            WHERE 1=1 {$sWhere}
        " );

        if (!is_array($sData) || intval($sData['nCnt']) == 0) {
            return $aResult;
        }

        $aResult['nTotalCount'] = $nTotalCount = intval( $sData['nCnt'] );
        $aResult['nTotalPage']  = $nTotalPage  = max( 1, (int)ceil( $nTotalCount / $nLimit ) );

        if ($nPage > $nTotalPage) {
            $aResult['nPage'] = $nPage = $nTotalPage;
        }
        $nStart = ($nPage - 1) * $nLimit;

        try {
            $oData = $oDB->getAll( "
                SELECT    P.`nIdx`, P.`cTitle`, P.`nHit`, P.`nCommentCnt`, P.`nFileCnt`, P.`dtDate`,
                          M.`cName`, M.`cPosition`
                FROM      `TBL_BOARD_POST` P
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = P.`nMemberIdx`
                WHERE     1=1 {$sWhere}
                ORDER BY  P.`nIdx` DESC
                LIMIT     {$nStart}, {$nLimit}
            " );

            // 글 번호 (최신 글이 큰 번호)
            for ($i = 0; $i < COUNT($oData); $i++) {
                $oData[$i]['nSeqNum'] = $nTotalCount - $nStart - $i;
            }
            $aResult['rows'] = $oData;
        } catch (Exception $e) { }

        return $aResult;
    }

    /**
     * 상단 고정글 (목록 1페이지 위에 표시)
     */
    public function getNoticeList( int $nBoardIdx ) : Array
    {
        try {
            return $this->connection('slave')->getAll( "
                SELECT    P.`nIdx`, P.`cTitle`, P.`nHit`, P.`nCommentCnt`, P.`nFileCnt`, P.`dtDate`,
                          M.`cName`, M.`cPosition`
                FROM      `TBL_BOARD_POST` P
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = P.`nMemberIdx`
                WHERE     P.`nBoardIdx` = {$nBoardIdx} AND P.`emDel` = 'N' AND P.`emNotice` = 'Y'
                ORDER BY  P.`nIdx` DESC
                LIMIT     10
            " );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 최근 글 (대시보드) : 지정한 게시판들에서 최신순
     */
    public function getRecent( Array $aBoardIdx, int $nLimit = 5 ) : Array
    {
        $aBoardIdx = array_filter( array_map( 'intval', $aBoardIdx ) );

        if (COUNT($aBoardIdx) == 0) {
            return [];
        }

        $sIn = implode( ',', $aBoardIdx );

        try {
            return $this->connection('slave')->getAll( "
                SELECT    P.`nIdx`, P.`cTitle`, P.`dtDate`, P.`nCommentCnt`, B.`cName` As `cBoardName`, M.`cName`
                FROM      `TBL_BOARD_POST` P
                JOIN      `TBL_BOARD` B ON B.`nIdx` = P.`nBoardIdx`
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = P.`nMemberIdx`
                WHERE     P.`nBoardIdx` IN ({$sIn}) AND P.`emDel` = 'N'
                ORDER BY  P.`nIdx` DESC
                LIMIT     {$nLimit}
            " );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 글 하나 (삭제된 글 제외)
     */
    public function getPost( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection('slave')->getRow( "
            SELECT    P.*, M.`cName`, M.`cPosition`, D.`cName` As `cDeptName`
            FROM      `TBL_BOARD_POST` P
            LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = P.`nMemberIdx`
            LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = M.`nDeptIdx`
            WHERE     P.`nIdx` = {$nIdx} AND P.`emDel` = 'N'
        " );
    }

    /**
     * 이전 / 다음 글 (같은 게시판)
     */
    public function getPrevNext( int $nBoardIdx, int $nIdx ) : Array
    {
        $oDB = $this->connection('slave');

        return [
            'prev' => $oDB->getRow( "SELECT `nIdx`, `cTitle` FROM `TBL_BOARD_POST` WHERE `nBoardIdx` = {$nBoardIdx} AND `emDel` = 'N' AND `nIdx` < {$nIdx} ORDER BY `nIdx` DESC LIMIT 1" ),
            'next' => $oDB->getRow( "SELECT `nIdx`, `cTitle` FROM `TBL_BOARD_POST` WHERE `nBoardIdx` = {$nBoardIdx} AND `emDel` = 'N' AND `nIdx` > {$nIdx} ORDER BY `nIdx` ASC LIMIT 1" ),
        ];
    }

    /**
     * 조회수 +1
     */
    public function addHit( int $nIdx ) : void
    {
        $this->connection('master')->query( "UPDATE `TBL_BOARD_POST` SET `nHit` = `nHit` + 1 WHERE `nIdx` = {$nIdx}" );
    }

    /**
     * 글 등록 → 새 글 번호
     */
    public function insertPost( Array $aParam ) : int
    {
        $oDB = $this->connection('master');

        $aParam['dtDate'] = date('Y-m-d H:i:s');

        if ($oDB->insert( 'TBL_BOARD_POST', $aParam )) {
            return intval( $oDB->getLastNo() );
        }

        return 0;
    }

    /**
     * 글 수정
     */
    public function updatePost( int $nIdx, Array $aParam ) : bool
    {
        if ($nIdx < 1 || COUNT($aParam) == 0) {
            return false;
        }

        return $this->connection('master')->update( 'TBL_BOARD_POST', [ 'param' => $aParam, 'where' => [ 'nIdx' => $nIdx ] ] );
    }

    /**
     * 글 삭제 (실제 삭제 대신 표시만 : 실수 복구·감사 목적)
     */
    public function deletePost( int $nIdx ) : bool
    {
        return $this->updatePost( $nIdx, [ 'emDel' => 'Y', 'dtUpdate' => date('Y-m-d H:i:s') ] );
    }

    /* ---------------------------------------------------------------------
     * 첨부
     * --------------------------------------------------------------------- */

    /**
     * 글의 첨부 목록
     */
    public function getFiles( int $nPostIdx ) : Array
    {
        return $this->connection('slave')->getAll( "
            SELECT `nIdx`, `cOrgName`, `nSize`, `nDown` FROM `TBL_BOARD_FILE` WHERE `nPostIdx` = {$nPostIdx} ORDER BY `nIdx`
        " );
    }

    /**
     * 첨부 하나 (+ 글·게시판 정보 : 다운로드 권한 확인용)
     */
    public function getFile( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection('slave')->getRow( "
            SELECT F.*, P.`nBoardIdx`, P.`nMemberIdx`, P.`emDel`
            FROM `TBL_BOARD_FILE` F
            JOIN `TBL_BOARD_POST` P ON P.`nIdx` = F.`nPostIdx`
            WHERE F.`nIdx` = {$nIdx}
        " );
    }

    /**
     * 첨부 등록
     */
    public function insertFile( int $nPostIdx, String $cOrgName, String $cSaveName, int $nSize ) : bool
    {
        return $this->connection('master')->insert( 'TBL_BOARD_FILE', [
            'nPostIdx'  => $nPostIdx,
            'cOrgName'  => $cOrgName,
            'cSaveName' => $cSaveName,
            'nSize'     => $nSize,
            'dtDate'    => date('Y-m-d H:i:s'),
        ] );
    }

    /**
     * 첨부 삭제 (DB 행 삭제 → 저장 경로 반환, 파일은 컨트롤러에서 지움)
     */
    public function deleteFile( int $nIdx, int $nPostIdx ) : String
    {
        $oDB   = $this->connection('master');
        $aFile = $oDB->getRow( "SELECT `cSaveName` FROM `TBL_BOARD_FILE` WHERE `nIdx` = {$nIdx} AND `nPostIdx` = {$nPostIdx}" );

        if (!is_array($aFile)) {
            return '';
        }

        $oDB->remove( 'TBL_BOARD_FILE', [ 'where' => [ 'nIdx' => $nIdx ] ] );

        return $aFile['cSaveName'];
    }

    /**
     * 다운로드 수 +1
     */
    public function addDown( int $nIdx ) : void
    {
        $this->connection('master')->query( "UPDATE `TBL_BOARD_FILE` SET `nDown` = `nDown` + 1 WHERE `nIdx` = {$nIdx}" );
    }

    /**
     * 글의 첨부 수 다시 세기
     */
    public function recountFile( int $nPostIdx ) : void
    {
        $this->connection('master')->query( "
            UPDATE `TBL_BOARD_POST`
            SET `nFileCnt` = (SELECT COUNT(1) FROM `TBL_BOARD_FILE` WHERE `nPostIdx` = {$nPostIdx})
            WHERE `nIdx` = {$nPostIdx}
        " );
    }

}
