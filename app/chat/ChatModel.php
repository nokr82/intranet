<?php
namespace App\chat;

use App\Model As models;
use Exception;

/**
 * 메신저 (TBL_CHAT_ROOM / TBL_CHAT_MEMBER / TBL_CHAT_MSG)
 *
 * 읽음 표시 원리
 *   참여자마다 "어디까지 읽었는지(nLastReadIdx = 메시지 번호)" 하나만 저장
 *   메시지 N 의 안 읽은 사람 수 = 참여자 중 nLastReadIdx < N 인 사람 수
 *   → 메시지마다 읽음 기록을 남기지 않아도 돼서 테이블이 커지지 않음
 */
Class ChatModel extends models
{
    public function __construct()
    {
    }

    /* =====================================================================
     * 방
     * ===================================================================== */

    /**
     * 내 대화방 목록 (+ 안 읽은 수, 마지막 메시지)
     */
    public function getRoomList( int $nMemberIdx ) : Array
    {
        try {
            $aRows = $this->connection()->getAll( "
                SELECT    R.`nIdx`, R.`emType`, R.`cName`, R.`nLastMsgIdx`, R.`dtLastMsg`,
                          CM.`nLastReadIdx`,
                          LM.`emType` As `emLastType`, LM.`txContent` As `cLastContent`, LM.`cOrgName` As `cLastFile`,
                          (SELECT COUNT(1) FROM `TBL_CHAT_MSG` M
                            WHERE M.`nRoomIdx` = R.`nIdx` AND M.`nIdx` > CM.`nLastReadIdx` AND M.`nMemberIdx` <> {$nMemberIdx} AND M.`emType` <> 'SYSTEM') As `nUnread`,
                          (SELECT COUNT(1) FROM `TBL_CHAT_MEMBER` X WHERE X.`nRoomIdx` = R.`nIdx` AND X.`emLeave` = 'N') As `nMemberCnt`
                FROM      `TBL_CHAT_MEMBER` CM
                JOIN      `TBL_CHAT_ROOM` R ON R.`nIdx` = CM.`nRoomIdx`
                LEFT JOIN `TBL_CHAT_MSG` LM ON LM.`nIdx` = R.`nLastMsgIdx`
                WHERE     CM.`nMemberIdx` = {$nMemberIdx} AND CM.`emLeave` = 'N'
                ORDER BY  IFNULL(R.`dtLastMsg`, R.`dtDate`) DESC
                LIMIT     200
            " );
        } catch (Exception $e) {
            return [];
        }

        // 1:1 방 이름 = 상대방 이름
        foreach ($aRows As $i => $aRow) {
            if ($aRow['emType'] == 'DIRECT') {
                $aRows[$i]['cName'] = $this->getDirectName( intval($aRow['nIdx']), $nMemberIdx );
            }
        }

        return $aRows;
    }

    /**
     * 1:1 방의 상대방 표시 이름
     */
    public function getDirectName( int $nRoomIdx, int $nMemberIdx ) : String
    {
        $aRow = $this->connection()->getRow( "
            SELECT M.`cName`, M.`cPosition`, M.`emUse`
            FROM `TBL_CHAT_MEMBER` CM JOIN `TBL_MEMBER` M ON M.`nIdx` = CM.`nMemberIdx`
            WHERE CM.`nRoomIdx` = {$nRoomIdx} AND CM.`nMemberIdx` <> {$nMemberIdx}
            LIMIT 1
        " );

        if (!is_array($aRow)) {
            return '(대화 상대 없음)';
        }

        return trim( $aRow['cName'].' '.$aRow['cPosition'] ).($aRow['emUse'] == 'N' ? ' (퇴사)' : '');
    }

    /**
     * 방 하나 + 내 참여 정보
     * - 그룹방은 나간 사람 접근 불가, 1:1 은 숨김(나감) 상태여도 접근 가능
     */
    public function getMyRoom( int $nRoomIdx, int $nMemberIdx )
    {
        if ($nRoomIdx < 1) {
            return '';
        }

        $aRoom = $this->connection()->getRow( "
            SELECT R.*, CM.`nLastReadIdx`, CM.`emLeave`
            FROM `TBL_CHAT_ROOM` R
            JOIN `TBL_CHAT_MEMBER` CM ON CM.`nRoomIdx` = R.`nIdx` AND CM.`nMemberIdx` = {$nMemberIdx}
            WHERE R.`nIdx` = {$nRoomIdx}
        " );

        if (!is_array($aRoom) || ($aRoom['emType'] == 'GROUP' && $aRoom['emLeave'] == 'Y')) {
            return '';
        }

        if ($aRoom['emType'] == 'DIRECT') {
            $aRoom['cName'] = $this->getDirectName( $nRoomIdx, $nMemberIdx );
        }

        return $aRoom;
    }

    /**
     * 방 참여자 목록 (읽음 위치 포함)
     */
    public function getRoomMembers( int $nRoomIdx ) : Array
    {
        return $this->connection()->getAll( "
            SELECT    CM.`nMemberIdx`, CM.`nLastReadIdx`, CM.`emLeave`, M.`cName`, M.`cPosition`, D.`cName` As `cDeptName`
            FROM      `TBL_CHAT_MEMBER` CM
            JOIN      `TBL_MEMBER` M ON M.`nIdx` = CM.`nMemberIdx`
            LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = M.`nDeptIdx`
            WHERE     CM.`nRoomIdx` = {$nRoomIdx}
            ORDER BY  M.`cName`
        " );
    }

    /**
     * 1:1 방 찾기 또는 만들기 → 방 번호
     * - cDirectKey(작은번호_큰번호) 유니크 → 같은 두 사람의 방은 하나만 생김
     */
    public function getOrCreateDirect( int $nMe, int $nOther ) : int
    {
        $cKey = min($nMe, $nOther).'_'.max($nMe, $nOther);
        $oDB  = $this->connection();

        $aRoom = $oDB->getRow( "SELECT `nIdx` FROM `TBL_CHAT_ROOM` WHERE `cDirectKey` = '{$cKey}'" );
        if (is_array($aRoom)) {
            // 내가 숨겨 둔 방이면 다시 보이게
            $oDB->update( 'TBL_CHAT_MEMBER', [ 'param' => [ 'emLeave' => 'N' ], 'where' => [ 'nRoomIdx' => $aRoom['nIdx'], 'nMemberIdx' => $nMe ] ] );
            return intval($aRoom['nIdx']);
        }

        $oDB->transBegin();

        $bOk = $oDB->insert( 'TBL_CHAT_ROOM', [
            'emType'     => 'DIRECT',
            'cDirectKey' => $cKey,
            'nCreateIdx' => $nMe,
            'dtDate'     => date('Y-m-d H:i:s'),
        ] );
        $nRoomIdx = $bOk ? intval( $oDB->getLastNo() ) : 0;

        if ($nRoomIdx > 0 && $this->addMember( $nRoomIdx, $nMe, 0 ) && $this->addMember( $nRoomIdx, $nOther, 0 )) {
            $oDB->transCommit();
            return $nRoomIdx;
        }

        $oDB->transRollback();

        // 동시에 같은 방을 만든 경우 (유니크 충돌) → 이미 생긴 방 사용
        $aRoom = $oDB->getRow( "SELECT `nIdx` FROM `TBL_CHAT_ROOM` WHERE `cDirectKey` = '{$cKey}'" );

        return is_array($aRoom) ? intval($aRoom['nIdx']) : 0;
    }

    /**
     * 그룹방 만들기 → 방 번호
     */
    public function createGroup( int $nMe, String $cName, Array $aMemberIdx ) : int
    {
        $oDB = $this->connection();
        $oDB->transBegin();

        $bOk = $oDB->insert( 'TBL_CHAT_ROOM', [
            'emType'     => 'GROUP',
            'cName'      => $cName,
            'cDirectKey' => null,
            'nCreateIdx' => $nMe,
            'dtDate'     => date('Y-m-d H:i:s'),
        ] );
        $nRoomIdx = $bOk ? intval( $oDB->getLastNo() ) : 0;

        if ($nRoomIdx < 1) {
            $oDB->transRollback();
            return 0;
        }

        foreach (array_unique( array_merge( [ $nMe ], $aMemberIdx ) ) As $nIdx) {
            if (!$this->addMember( $nRoomIdx, intval($nIdx), 0 )) {
                $oDB->transRollback();
                return 0;
            }
        }

        $oDB->transCommit();

        return $nRoomIdx;
    }

    /**
     * 참여자 추가 (이미 있으면 다시 참여 처리)
     * nLastReadIdx : 들어오기 전 메시지는 "읽은 것"으로 → 예전 메시지의 안 읽은 수에 안 잡힘
     */
    public function addMember( int $nRoomIdx, int $nMemberIdx, int $nLastReadIdx ) : bool
    {
        $sQuery = "
            INSERT INTO `TBL_CHAT_MEMBER` (`nRoomIdx`, `nMemberIdx`, `nLastReadIdx`, `emLeave`, `dtJoin`)
            VALUES ({$nRoomIdx}, {$nMemberIdx}, {$nLastReadIdx}, 'N', NOW())
            ON DUPLICATE KEY UPDATE `emLeave` = 'N', `nLastReadIdx` = GREATEST(`nLastReadIdx`, VALUES(`nLastReadIdx`)), `dtJoin` = NOW()
        ";

        return $this->connection()->query( $sQuery ) !== false;
    }

    /**
     * 방 나가기
     */
    public function leaveRoom( int $nRoomIdx, int $nMemberIdx ) : bool
    {
        return $this->connection()->update( 'TBL_CHAT_MEMBER', [ 'param' => [ 'emLeave' => 'Y' ], 'where' => [ 'nRoomIdx' => $nRoomIdx, 'nMemberIdx' => $nMemberIdx ] ] );
    }

    /**
     * 그룹방 이름 변경
     */
    public function renameRoom( int $nRoomIdx, String $cName ) : bool
    {
        return $this->connection()->update( 'TBL_CHAT_ROOM', [ 'param' => [ 'cName' => $cName ], 'where' => [ 'nIdx' => $nRoomIdx ] ] );
    }

    /* =====================================================================
     * 메시지
     * ===================================================================== */

    /**
     * 메시지 저장 → 새 메시지 번호
     * - 보낸 사람은 자기 메시지를 읽은 것으로 처리
     * - 1:1 방은 숨겨 둔 상대에게도 다시 보이게 (emLeave = N)
     */
    public function addMessage( int $nRoomIdx, int $nMemberIdx, String $emType, String $cContent, Array $aFile = [] ) : int
    {
        $oDB = $this->connection();

        $bOk = $oDB->insert( 'TBL_CHAT_MSG', [
            'nRoomIdx'   => $nRoomIdx,
            'nMemberIdx' => $nMemberIdx,
            'emType'     => $emType,
            'txContent'  => $cContent,
            'cOrgName'   => isset($aFile['cOrgName']) ? $aFile['cOrgName'] : '',
            'cSaveName'  => isset($aFile['cSaveName']) ? $aFile['cSaveName'] : '',
            'cMime'      => isset($aFile['cMime']) ? $aFile['cMime'] : '',
            'nSize'      => isset($aFile['nSize']) ? intval($aFile['nSize']) : 0,
            'dtDate'     => date('Y-m-d H:i:s'),
        ] );

        if (!$bOk) {
            return 0;
        }

        $nMsgIdx = intval( $oDB->getLastNo() );
        $cNow    = date('Y-m-d H:i:s');

        $oDB->query( "UPDATE `TBL_CHAT_ROOM` SET `nLastMsgIdx` = {$nMsgIdx}, `dtLastMsg` = '{$cNow}' WHERE `nIdx` = {$nRoomIdx}" );

        if ($nMemberIdx > 0) {
            $this->markRead( $nRoomIdx, $nMemberIdx, $nMsgIdx );
        }

        // 1:1 방 : 숨겨 둔 사람도 새 메시지가 오면 목록에 다시 나타남
        $oDB->query( "
            UPDATE `TBL_CHAT_MEMBER` CM JOIN `TBL_CHAT_ROOM` R ON R.`nIdx` = CM.`nRoomIdx`
            SET CM.`emLeave` = 'N'
            WHERE CM.`nRoomIdx` = {$nRoomIdx} AND R.`emType` = 'DIRECT' AND CM.`emLeave` = 'Y'
        " );

        return $nMsgIdx;
    }

    /**
     * nAfterIdx 이후 새 메시지 (폴링)
     */
    public function getMessagesAfter( int $nRoomIdx, int $nAfterIdx, int $nLimit = 100 ) : Array
    {
        return $this->connection()->getAll( "
            SELECT    G.`nIdx`, G.`nMemberIdx`, G.`emType`, G.`txContent`, G.`cOrgName`, G.`nSize`, G.`dtDate`,
                      M.`cName`, M.`cPosition`
            FROM      `TBL_CHAT_MSG` G
            LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = G.`nMemberIdx`
            WHERE     G.`nRoomIdx` = {$nRoomIdx} AND G.`nIdx` > {$nAfterIdx}
            ORDER BY  G.`nIdx` ASC
            LIMIT     {$nLimit}
        " );
    }

    /**
     * nBeforeIdx 이전 메시지 (위로 스크롤 / 처음 열 때 최근 50개)
     * nBeforeIdx = 0 이면 가장 최근부터
     */
    public function getMessagesBefore( int $nRoomIdx, int $nBeforeIdx, int $nLimit = 50 ) : Array
    {
        $sBefore = $nBeforeIdx > 0 ? " AND G.`nIdx` < {$nBeforeIdx} " : '';

        $aRows = $this->connection()->getAll( "
            SELECT    G.`nIdx`, G.`nMemberIdx`, G.`emType`, G.`txContent`, G.`cOrgName`, G.`nSize`, G.`dtDate`,
                      M.`cName`, M.`cPosition`
            FROM      `TBL_CHAT_MSG` G
            LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = G.`nMemberIdx`
            WHERE     G.`nRoomIdx` = {$nRoomIdx} {$sBefore}
            ORDER BY  G.`nIdx` DESC
            LIMIT     {$nLimit}
        " );

        // 화면에는 오래된 것부터
        return array_reverse( $aRows );
    }

    /**
     * 메시지 하나 (파일 다운로드용)
     */
    public function getMessage( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection()->getRow( "SELECT * FROM `TBL_CHAT_MSG` WHERE `nIdx` = {$nIdx}" );
    }

    /**
     * 읽음 처리 (뒤로 가지 않게 GREATEST)
     */
    public function markRead( int $nRoomIdx, int $nMemberIdx, int $nMsgIdx ) : void
    {
        if ($nMsgIdx < 1) {
            return;
        }

        $this->connection()->query( "
            UPDATE `TBL_CHAT_MEMBER` SET `nLastReadIdx` = GREATEST(`nLastReadIdx`, {$nMsgIdx})
            WHERE `nRoomIdx` = {$nRoomIdx} AND `nMemberIdx` = {$nMemberIdx}
        " );
    }

    /**
     * 내 전체 안 읽은 메시지 수 (상단 배지)
     */
    public function getUnreadTotal( int $nMemberIdx ) : int
    {
        $aRow = $this->connection()->getRow( "
            SELECT COUNT(1) As `nCnt`
            FROM `TBL_CHAT_MEMBER` CM
            JOIN `TBL_CHAT_MSG` M ON M.`nRoomIdx` = CM.`nRoomIdx` AND M.`nIdx` > CM.`nLastReadIdx`
            WHERE CM.`nMemberIdx` = {$nMemberIdx} AND CM.`emLeave` = 'N'
              AND M.`nMemberIdx` <> {$nMemberIdx} AND M.`emType` <> 'SYSTEM'
        " );

        return is_array($aRow) ? intval($aRow['nCnt']) : 0;
    }

    /**
     * 크롬 알림 기준 번호 : 저장된 지 5초 지난 마지막 메시지 번호
     * - 보고 있는 방의 새 메시지는 2~3초 안에 읽음 처리되므로, 조금 기다려야 보고 있는 대화까지 알림이 뜨지 않음
     */
    public function getNotifyLastIdx() : int
    {
        $aRow = $this->connection()->getRow( "
            SELECT `nIdx` FROM `TBL_CHAT_MSG` WHERE `dtDate` <= '".date( 'Y-m-d H:i:s', time() - 5 )."'
            ORDER BY `nIdx` DESC LIMIT 1
        " );

        return is_array($aRow) ? intval($aRow['nIdx']) : 0;
    }

    /**
     * 크롬 알림용 안 읽은 새 메시지 (nAfterIdx 초과 ~ nLastIdx 이하) : 방마다 마지막 메시지 하나 + 건수
     */
    public function getNotifyRows( int $nMemberIdx, int $nAfterIdx, int $nLastIdx ) : Array
    {
        return $this->connection()->getAll( "
            SELECT    X.`nRoomIdx`, X.`nMsgIdx`, X.`nCnt`, R.`emType` As `emRoomType`, R.`cName` As `cRoomName`,
                      G.`emType`, G.`txContent`, G.`cOrgName`, M.`cName`, M.`cPosition`
            FROM      (
                          SELECT   CM.`nRoomIdx`, MAX(N.`nIdx`) As `nMsgIdx`, COUNT(1) As `nCnt`
                          FROM     `TBL_CHAT_MEMBER` CM
                          JOIN     `TBL_CHAT_MSG` N ON N.`nRoomIdx` = CM.`nRoomIdx` AND N.`nIdx` > CM.`nLastReadIdx`
                          WHERE    CM.`nMemberIdx` = {$nMemberIdx} AND CM.`emLeave` = 'N'
                            AND    N.`nIdx` > {$nAfterIdx} AND N.`nIdx` <= {$nLastIdx}
                            AND    N.`nMemberIdx` <> {$nMemberIdx} AND N.`emType` <> 'SYSTEM'
                          GROUP BY CM.`nRoomIdx`
                      ) X
            JOIN      `TBL_CHAT_MSG` G ON G.`nIdx` = X.`nMsgIdx`
            JOIN      `TBL_CHAT_ROOM` R ON R.`nIdx` = X.`nRoomIdx`
            LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = G.`nMemberIdx`
            ORDER BY  X.`nMsgIdx` ASC
            LIMIT     50
        " );
    }

    /**
     * 대화 상대로 고를 수 있는 직원 (사용 중, 나 제외)
     */
    public function getMemberList( int $nMe ) : Array
    {
        return $this->connection()->getAll( "
            SELECT    M.`nIdx`, M.`cName`, M.`cPosition`, D.`cName` As `cDeptName`
            FROM      `TBL_MEMBER` M
            LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = M.`nDeptIdx`
            WHERE     M.`emUse` = 'Y' AND M.`nIdx` <> {$nMe}
            ORDER BY  D.`nSort`, M.`cName`
            LIMIT     1000
        " );
    }

    /**
     * 사용 중인 직원 번호만 걸러내기 (초대·방 만들기 입력 검증)
     */
    public function filterActiveMember( Array $aIdx ) : Array
    {
        $aIdx = array_values( array_unique( array_filter( array_map( 'intval', $aIdx ) ) ) );

        if (COUNT($aIdx) == 0) {
            return [];
        }

        $aRows = $this->connection()->getAll( "
            SELECT `nIdx` FROM `TBL_MEMBER` WHERE `emUse` = 'Y' AND `nIdx` IN (".implode( ',', $aIdx ).")
        " );

        return array_map( function ($a) { return intval($a['nIdx']); }, $aRows );
    }

}
