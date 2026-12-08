<?php
namespace App\board;

use App\Model As models;
use App\board\PollPolicy;

/**
 * 게시판 투표 (TBL_BOARD_POLL / _ITEM / _VOTE)
 *
 * 동시 요청 : 투표 저장과 투표 내용 수정은 트랜잭션에서 TBL_BOARD_POLL 행을 FOR UPDATE 로 잠근 뒤 처리
 *   (잠금 조회가 트랜잭션의 첫 문장이어야 그 뒤 조회가 앞 요청의 결과를 본다)
 */
Class PollModel extends models
{
    private static $bReady = null;

    public function __construct()
    {
    }

    /**
     * 투표 테이블 3개가 있는지 (git pull 만 한 서버에서도 게시판이 그대로 동작하도록)
     */
    public function isReady() : bool
    {
        if (self::$bReady === null) {
            $aRows = $this->connection()->getAll( "SHOW TABLES LIKE 'TBL\\_BOARD\\_POLL%'" );
            self::$bReady = is_array($aRows) && COUNT($aRows) >= 3;
        }
        return self::$bReady;
    }

    /**
     * 글의 투표 (없으면 null)
     */
    public function getByPost( int $nPostIdx ) : ?Array
    {
        $aRow = $this->connection()->getRow( "SELECT * FROM `TBL_BOARD_POLL` WHERE `nPostIdx` = {$nPostIdx}" );
        return is_array($aRow) ? $aRow : null;
    }

    public function getItems( int $nPollIdx ) : Array
    {
        return $this->connection()->getAll( "SELECT `nIdx`, `cName` FROM `TBL_BOARD_POLL_ITEM` WHERE `nPollIdx` = {$nPollIdx} ORDER BY `nSort`, `nIdx`" );
    }

    /**
     * 투표 기록. 이름은 bWithName 일 때만 조회 (무기명 투표는 이름을 읽지 않음)
     */
    public function getVotes( int $nPollIdx, bool $bWithName ) : Array
    {
        $cCols = $bWithName ? ', M.`cName`, M.`cPosition`' : '';
        $cJoin = $bWithName ? 'LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = V.`nMemberIdx`' : '';

        return $this->connection()->getAll( "
            SELECT   V.`nItemIdx`, V.`nMemberIdx` {$cCols}
            FROM     `TBL_BOARD_POLL_VOTE` V {$cJoin}
            WHERE    V.`nPollIdx` = {$nPollIdx}
            ORDER BY V.`dtDate`, V.`nMemberIdx`
        " );
    }

    /**
     * 투표 수 (조회 실패면 null)
     */
    public function countVote( int $nPollIdx ) : ?int
    {
        $aRow = $this->connection()->getRow( "SELECT COUNT(*) As `nCnt` FROM `TBL_BOARD_POLL_VOTE` WHERE `nPollIdx` = {$nPollIdx}" );
        return is_array($aRow) ? intval($aRow['nCnt']) : null;
    }

    /**
     * 투표 만들기·바꾸기·없애기 (한 표라도 있으면 바꾸지 않음)
     * aNew : PollPolicy::parseInput 결과, null 이면 투표 없애기
     * return : [ result, msg ]
     */
    public function savePoll( int $nPostIdx, ?Array $aNew ) : Array
    {
        return $this->inTransaction( function () use ( $nPostIdx, $aNew ) {
            $oDB   = $this->connection();
            $aPoll = $oDB->getRow( "SELECT * FROM `TBL_BOARD_POLL` WHERE `nPostIdx` = {$nPostIdx} FOR UPDATE" );

            if (is_array($aPoll)) {
                $nPollIdx = intval($aPoll['nIdx']);

                if ($aNew !== null && PollPolicy::isSame( $aPoll, array_column( $this->getItems($nPollIdx), 'cName' ), $aNew )) {
                    return '';
                }

                $nVote = $this->countVote( $nPollIdx );
                if ($nVote === null) {
                    return '투표 저장에 실패했습니다.';
                }
                if ($nVote > 0) {
                    return '그 사이 투표가 시작되어 투표 내용은 바꿀 수 없습니다.';
                }

                if (!$oDB->remove( 'TBL_BOARD_POLL_ITEM', [ 'where' => [ 'nPollIdx' => $nPollIdx ] ] )
                    || !$oDB->remove( 'TBL_BOARD_POLL', [ 'where' => [ 'nIdx' => $nPollIdx ] ] )) {
                    return '투표 저장에 실패했습니다.';
                }
            }

            if ($aNew === null) {
                return '';
            }

            $bOk = $oDB->insert( 'TBL_BOARD_POLL', [
                'nPostIdx'    => $nPostIdx,
                'emMulti'     => $aNew['emMulti'],
                'emAnonymous' => $aNew['emAnonymous'],
                'dtEnd'       => $aNew['dtEnd'],
                'dtDate'      => date('Y-m-d H:i:s'),
            ] );
            if (!$bOk) {
                return '투표 저장에 실패했습니다.';
            }

            $nPollIdx = intval( $oDB->getLastNo() );
            foreach ($aNew['items'] As $nSort => $cName) {
                if (!$oDB->insert( 'TBL_BOARD_POLL_ITEM', [ 'nPollIdx' => $nPollIdx, 'cName' => $cName, 'nSort' => $nSort ] )) {
                    return '투표 저장에 실패했습니다.';
                }
            }

            return '';
        } );
    }

    /**
     * 투표가 시작된 뒤 마감 일시만 바꾸기 (마감된 투표는 불가)
     */
    public function saveEnd( int $nPollIdx, ?String $dtEnd, String $dtNow ) : Array
    {
        return $this->inTransaction( function () use ( $nPollIdx, $dtEnd, $dtNow ) {
            $oDB   = $this->connection();
            $aPoll = $oDB->getRow( "SELECT * FROM `TBL_BOARD_POLL` WHERE `nIdx` = {$nPollIdx} FOR UPDATE" );

            if (!is_array($aPoll)) {
                return '없는 투표입니다.';
            }
            if ((string)$aPoll['dtEnd'] === (string)$dtEnd) {
                return '';
            }
            if (PollPolicy::isClosed( $aPoll, $dtNow )) {
                return '마감된 투표는 마감 일시를 바꿀 수 없습니다.';
            }

            return $oDB->update( 'TBL_BOARD_POLL', [ 'param' => [ 'dtEnd' => $dtEnd ], 'where' => [ 'nIdx' => $nPollIdx ] ] ) ? '' : '투표 저장에 실패했습니다.';
        } );
    }

    /**
     * 투표하기·바꾸기·취소 (aChosen 이 비면 취소)
     */
    public function vote( int $nPollIdx, int $nMemberIdx, Array $aChosen, String $dtNow ) : Array
    {
        return $this->inTransaction( function () use ( $nPollIdx, $nMemberIdx, $aChosen, $dtNow ) {
            $oDB   = $this->connection();
            $aPoll = $oDB->getRow( "SELECT * FROM `TBL_BOARD_POLL` WHERE `nIdx` = {$nPollIdx} FOR UPDATE" );

            if (!is_array($aPoll)) {
                return '없는 투표입니다. 새로고침해 주세요.';
            }
            if (PollPolicy::isClosed( $aPoll, $dtNow )) {
                return '마감된 투표입니다.';
            }

            $aValid = array_map( 'intval', array_column( $this->getItems($nPollIdx), 'nIdx' ) );
            $cMsg   = PollPolicy::checkChoice( $aPoll, $aValid, $aChosen );
            if ($cMsg !== '') {
                return $cMsg;
            }

            if (!$oDB->remove( 'TBL_BOARD_POLL_VOTE', [ 'where' => [ 'nPollIdx' => $nPollIdx, 'nMemberIdx' => $nMemberIdx ] ] )) {
                return '투표에 실패했습니다.';
            }
            foreach ($aChosen As $nItemIdx) {
                $bOk = $oDB->insert( 'TBL_BOARD_POLL_VOTE', [
                    'nPollIdx'   => $nPollIdx,
                    'nItemIdx'   => intval($nItemIdx),
                    'nMemberIdx' => $nMemberIdx,
                    'dtDate'     => date('Y-m-d H:i:s'),
                ] );
                if (!$bOk) {
                    return '투표에 실패했습니다.';
                }
            }

            return '';
        } );
    }

    /**
     * 지금 마감
     */
    public function close( int $nPollIdx, String $dtNow ) : bool
    {
        $oDB   = $this->connection();
        $cNow  = $oDB->escapeString( $dtNow );

        return $oDB->query( "UPDATE `TBL_BOARD_POLL` SET `dtClose` = '{$cNow}' WHERE `nIdx` = {$nPollIdx} AND `dtClose` IS NULL" ) !== false;
    }

    /**
     * 주어진 글 중 투표가 있는 글 번호 (목록 표시용)
     */
    public function getPostIdxWithPoll( Array $aPostIdx ) : Array
    {
        $aPostIdx = array_filter( array_map( 'intval', $aPostIdx ) );
        if (COUNT($aPostIdx) == 0 || !$this->isReady()) {
            return [];
        }

        $aRows = $this->connection()->getAll( "SELECT `nPostIdx` FROM `TBL_BOARD_POLL` WHERE `nPostIdx` IN (".implode(',', $aPostIdx).")" );

        return array_map( 'intval', array_column( $aRows, 'nPostIdx' ) );
    }

    /**
     * fnWork 가 빈 문자열을 돌려주면 커밋, 아니면 되돌리고 그 문구를 반환
     */
    private function inTransaction( callable $fnWork ) : Array
    {
        $oDB   = $this->connection();
        $bDone = false;

        $oDB->transBegin();

        try {
            $cMsg = $fnWork();
            if ($cMsg === '') {
                $oDB->transCommit();
                $bDone = true;
            }
            return [ 'result' => $cMsg === '', 'msg' => $cMsg ];
        } finally {
            if (!$bDone) {
                $oDB->transRollback();
            }
        }
    }
}
