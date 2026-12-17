<?php
namespace App\task;

use App\Model As models;
use Exception;

/**
 * 업무 (TBL_TASK)
 * 모든 조회는 selectSql() 의 조인 값(담당자·부서·프로젝트)을 함께 돌려준다
 * → TaskPolicy 가 이 값으로 권한을 판정하므로 빠지면 안 됨
 */
Class TaskModel extends models
{
    public static $aStatusName = [
        'TODO'  => '할 일',
        'DOING' => '진행 중',
        'HOLD'  => '보류',
        'DONE'  => '완료',
    ];

    public static $aPriorityName = [
        'HIGH'   => '높음',
        'NORMAL' => '보통',
        'LOW'    => '낮음',
    ];

    public function __construct()
    {
    }

    /**
     * 업무 조회 공통 SELECT ~ JOIN (WHERE 는 호출한 쪽에서 붙임)
     * 별칭 : T 업무, A 담당자, AD 담당자 부서, P 프로젝트
     */
    private function selectSql() : String
    {
        return "
            SELECT    T.*,
                      COALESCE( A.`cName`, '' )      AS `cAssignName`,
                      COALESCE( A.`nDeptIdx`, 0 )    AS `nAssignDeptIdx`,
                      COALESCE( AD.`cName`, '' )     AS `cAssignDeptName`,
                      COALESCE( P.`cName`, '' )      AS `cProjectName`,
                      COALESCE( P.`emScope`, '' )    AS `emProjectScope`,
                      COALESCE( P.`nDeptIdx`, 0 )    AS `nProjectDeptIdx`,
                      COALESCE( P.`emDel`, 'N' )     AS `emProjectDel`,
                      COALESCE( P.`emClose`, 'N' )   AS `emProjectClose`,
                      ( SELECT COUNT(*) FROM `TBL_TASK_FILE` F WHERE F.`nTaskIdx` = T.`nIdx` ) AS `nFileCnt`
            FROM      `TBL_TASK` T
            LEFT JOIN `TBL_MEMBER` A  ON A.`nIdx`  = T.`nAssignIdx`
            LEFT JOIN `TBL_DEPT`   AD ON AD.`nIdx` = A.`nDeptIdx`
            LEFT JOIN `TBL_PROJECT` P ON P.`nIdx`  = T.`nProjectIdx`
        ";
    }

    /**
     * 업무 하나 (삭제된 업무도 돌려줌 → 판정은 TaskPolicy 가 emDel 로)
     */
    public function getTask( int $nIdx ) : ?Array
    {
        if ($nIdx < 1) {
            return null;
        }

        $aRow = $this->connection()->getRow( $this->selectSql()." WHERE T.`nIdx` = {$nIdx}" );

        return is_array( $aRow ) ? $aRow : null;
    }

    /**
     * 내가 담당인 업무 (삭제·삭제된 프로젝트 제외)
     * bDone false : 완료 아닌 것 / true : 최근 30일 안에 완료한 것
     * 정렬 : 마감일 빠른 순 (마감 없음 마지막) → 우선순위 → 번호
     */
    public function getMyList( int $nMemberIdx, bool $bDone ) : Array
    {
        if ($nMemberIdx < 1) {
            return [];
        }

        if ($bDone) {
            $cCond  = "T.`emStatus` = 'DONE' AND T.`dtDone` >= '".date( 'Y-m-d H:i:s', strtotime( '-30 days' ) )."'";
            $cOrder = "T.`dtDone` DESC, T.`nIdx` DESC";
        }
        else {
            $cCond  = "T.`emStatus` <> 'DONE'";
            $cOrder = "( T.`dDue` IS NULL ), T.`dDue`, FIELD( T.`emPriority`, 'HIGH', 'NORMAL', 'LOW' ), T.`nIdx`";
        }

        try {
            $aList = $this->connection()->getAll( $this->selectSql()."
                WHERE     T.`nAssignIdx` = {$nMemberIdx} AND T.`emDel` = 'N'
                  AND     ( T.`nProjectIdx` = 0 OR COALESCE( P.`emDel`, 'N' ) = 'N' )
                  AND     {$cCond}
                ORDER BY  {$cOrder}
                LIMIT     500
            " );
        } catch (Exception $e) {
            return [];
        }

        return is_array( $aList ) ? $aList : [];
    }

    /**
     * 업무 등록 → 새 번호 (실패 0), dtDate 자동
     */
    public function insertTask( Array $aParam ) : int
    {
        $oDB = $this->connection();

        $aParam += [
            'nProjectIdx' => 0,
            'nAssignIdx'  => 0,
            'emShare'     => 'N',
            'txContent'   => '',
            'emStatus'    => 'TODO',
            'emPriority'  => 'NORMAL',
        ];
        $aParam['dtDate'] = date( 'Y-m-d H:i:s' );

        if ($oDB->insert( 'TBL_TASK', $aParam )) {
            return intval( $oDB->getLastNo() );
        }

        return 0;
    }

    /**
     * 상태 변경 : DONE 으로 "새로" 바뀐 경우에만 true (알림을 한 번만 보내기 위함)
     * 그 외 상태로 바꾸면 완료 일시를 비우고 항상 false
     */
    public function changeStatus( int $nIdx, String $emStatus ) : bool
    {
        if ($nIdx < 1 || !isset( self::$aStatusName[ $emStatus ] )) {
            return false;
        }

        $oDB  = $this->connection();
        $cNow = date( 'Y-m-d H:i:s' );

        if ($emStatus == 'DONE') {
            $oDB->query( "
                UPDATE `TBL_TASK` SET `emStatus` = 'DONE', `dtDone` = '{$cNow}', `dtUpdate` = '{$cNow}'
                WHERE `nIdx` = {$nIdx} AND `emStatus` <> 'DONE'
            " );
            $aRow = $oDB->getRow( "SELECT ROW_COUNT() AS `nCnt`" );

            return is_array( $aRow ) && intval( $aRow['nCnt'] ) == 1;
        }

        $oDB->query( "
            UPDATE `TBL_TASK` SET `emStatus` = '{$emStatus}', `dtDone` = NULL, `dtUpdate` = '{$cNow}'
            WHERE `nIdx` = {$nIdx}
        " );

        return false;
    }

    /**
     * 내 담당 미완료(TODO·DOING·HOLD) 업무 수 (목록과 같은 기준 : 삭제·삭제된 프로젝트 제외)
     */
    public function countMyOpen( int $nMemberIdx ) : int
    {
        if ($nMemberIdx < 1) {
            return 0;
        }

        try {
            $aRow = $this->connection()->getRow( "
                SELECT    COUNT(*) AS `nCnt`
                FROM      `TBL_TASK` T
                LEFT JOIN `TBL_PROJECT` P ON P.`nIdx` = T.`nProjectIdx`
                WHERE     T.`nAssignIdx` = {$nMemberIdx} AND T.`emDel` = 'N'
                  AND     T.`emStatus` IN ( 'TODO', 'DOING', 'HOLD' )
                  AND     ( T.`nProjectIdx` = 0 OR COALESCE( P.`emDel`, 'N' ) = 'N' )
            " );
        } catch (Exception $e) {
            return 0;
        }

        return is_array( $aRow ) ? intval( $aRow['nCnt'] ) : 0;
    }

    /**
     * 업무 수정 (내용 항목만 : 상태는 changeStatus, 프로젝트는 고정)
     * 허용 키 : cTitle, txContent, emPriority, dDue(null 가능), nAssignIdx, emShare
     */
    public function updateTask( int $nIdx, Array $aParam ) : bool
    {
        if ($nIdx < 1) {
            return false;
        }

        $aAllow = [ 'cTitle', 'txContent', 'emPriority', 'dDue', 'nAssignIdx', 'emShare' ];
        $aSet   = [];
        foreach ($aAllow As $cKey) {
            if (array_key_exists( $cKey, $aParam )) {
                $aSet[$cKey] = $aParam[$cKey];
            }
        }
        if (COUNT( $aSet ) == 0) {
            return false;
        }
        $aSet['dtUpdate'] = date( 'Y-m-d H:i:s' );

        return $this->connection()->update( 'TBL_TASK', [ 'param' => $aSet, 'where' => [ 'nIdx' => $nIdx ] ] );
    }

    /**
     * 업무 삭제 (논리 삭제)
     */
    public function removeTask( int $nIdx ) : bool
    {
        if ($nIdx < 1) {
            return false;
        }

        return $this->connection()->update( 'TBL_TASK', [
            'param' => [ 'emDel' => 'Y', 'dtUpdate' => date( 'Y-m-d H:i:s' ) ],
            'where' => [ 'nIdx' => $nIdx ],
        ] );
    }

    /**
     * 완료 알림 받을 사람 번호 목록 (int 배열)
     */
    public function getNotifyIdx( int $nTaskIdx ) : Array
    {
        if ($nTaskIdx < 1) {
            return [];
        }

        try {
            $aList = $this->connection()->getAll( "
                SELECT `nMemberIdx` FROM `TBL_TASK_NOTIFY` WHERE `nTaskIdx` = {$nTaskIdx} ORDER BY `nMemberIdx`
            " );
        } catch (Exception $e) {
            return [];
        }

        $aResult = [];
        foreach (( is_array( $aList ) ? $aList : [] ) As $aRow) {
            $aResult[] = intval( $aRow['nMemberIdx'] );
        }

        return $aResult;
    }

    /**
     * 완료 알림 대상 저장 (전부 지우고 다시 넣기)
     */
    public function setNotify( int $nTaskIdx, Array $aMemberIdx ) : void
    {
        if ($nTaskIdx < 1) {
            return;
        }

        $oDB = $this->connection();
        $oDB->remove( 'TBL_TASK_NOTIFY', [ 'where' => [ 'nTaskIdx' => $nTaskIdx ] ] );

        foreach (array_unique( array_map( 'intval', $aMemberIdx ) ) As $nMemIdx) {
            if ($nMemIdx > 0) {
                $oDB->insert( 'TBL_TASK_NOTIFY', [ 'nTaskIdx' => $nTaskIdx, 'nMemberIdx' => $nMemIdx ] );
            }
        }
    }

    /**
     * 담당자·알림 후보 : 사용 중(emUse='Y') 직원만
     * 부서 프로젝트 → 그 부서원, 전사 프로젝트·개인(0) → 전 직원
     * 없는·삭제된 프로젝트, 부서 없는 부서 프로젝트 → 빈 배열
     * 각 행 : nIdx, cName, cPosition, cDeptName
     */
    public function getCandidates( int $nProjectIdx ) : Array
    {
        $cWhere = "M.`emUse` = 'Y'";

        if ($nProjectIdx > 0) {
            try {
                $aProject = $this->connection()->getRow( "
                    SELECT `emScope`, `nDeptIdx`, `emDel` FROM `TBL_PROJECT` WHERE `nIdx` = {$nProjectIdx}
                " );
            } catch (Exception $e) {
                return [];
            }

            if (!is_array( $aProject ) || $aProject['emDel'] == 'Y') {
                return [];
            }
            if ($aProject['emScope'] == 'DEPT') {
                $nDeptIdx = intval( $aProject['nDeptIdx'] );
                if ($nDeptIdx < 1) {
                    return [];
                }
                $cWhere .= " AND M.`nDeptIdx` = {$nDeptIdx}";
            }
        }

        try {
            $aList = $this->connection()->getAll( "
                SELECT    M.`nIdx`, M.`cName`, M.`cPosition`, COALESCE( D.`cName`, '' ) AS `cDeptName`
                FROM      `TBL_MEMBER` M
                LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = M.`nDeptIdx`
                WHERE     {$cWhere}
                ORDER BY  M.`cName`, M.`nIdx`
            " );
        } catch (Exception $e) {
            return [];
        }

        return is_array( $aList ) ? $aList : [];
    }

    /**
     * 요약 공개 조건 SQL (TaskPolicy::canSummary 와 같은 규칙 : 삭제 아님, 나만 보기 아님, 프로젝트 삭제 아님)
     * 별칭 T 업무, P 프로젝트가 조인된 쿼리에서 사용
     */
    private function summaryCond() : String
    {
        return "T.`emDel` = 'N'
                AND NOT ( T.`nProjectIdx` = 0 AND T.`emShare` = 'N' )
                AND COALESCE( P.`emDel`, 'N' ) = 'N'";
    }

    /**
     * 부서 현황 : 그 부서 사용 중 직원별 건수
     * 대상 = 담당자가 그 부서원인 요약 공개 업무 (전사 프로젝트 업무 포함)
     * 지연 = TaskPolicy::isOverdue 와 같은 규칙 (마감일 < 오늘, TODO·DOING)
     * $dToday : 오늘(Y-m-d), $dWeekStart : 이번 주 월요일(Y-m-d)
     * 각 행 : nIdx, cName, cPosition, nTodo, nDoing, nHold, nOverdue, nWeekDone
     */
    public function getDeptStat( int $nDeptIdx, String $dToday, String $dWeekStart ) : Array
    {
        if ($nDeptIdx < 1) {
            return [];
        }

        $oDB = $this->connection();
        // 날짜 형식이 아니면 건수가 틀어지지 않도록 기본값 사용
        $dToday     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $dToday ) ? $dToday : date( 'Y-m-d' );
        $dWeekStart = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $dWeekStart ) ? $dWeekStart : date( 'Y-m-d', strtotime( 'monday this week' ) );
        $dToday     = $oDB->escapeString( $dToday );
        $cWeekStart = $oDB->escapeString( $dWeekStart.' 00:00:00' );

        $cOk = "( T.`nIdx` IS NOT NULL AND ".$this->summaryCond()." )";

        try {
            $aList = $oDB->getAll( "
                SELECT    M.`nIdx`, M.`cName`, M.`cPosition`,
                          COALESCE( SUM( CASE WHEN {$cOk} AND T.`emStatus` = 'TODO'  THEN 1 ELSE 0 END ), 0 ) AS `nTodo`,
                          COALESCE( SUM( CASE WHEN {$cOk} AND T.`emStatus` = 'DOING' THEN 1 ELSE 0 END ), 0 ) AS `nDoing`,
                          COALESCE( SUM( CASE WHEN {$cOk} AND T.`emStatus` = 'HOLD'  THEN 1 ELSE 0 END ), 0 ) AS `nHold`,
                          COALESCE( SUM( CASE WHEN {$cOk} AND T.`dDue` IS NOT NULL AND T.`dDue` < '{$dToday}'
                                               AND T.`emStatus` IN ( 'TODO', 'DOING' ) THEN 1 ELSE 0 END ), 0 ) AS `nOverdue`,
                          COALESCE( SUM( CASE WHEN {$cOk} AND T.`emStatus` = 'DONE' AND T.`dtDone` >= '{$cWeekStart}' THEN 1 ELSE 0 END ), 0 ) AS `nWeekDone`
                FROM      `TBL_MEMBER` M
                LEFT JOIN `TBL_TASK` T    ON T.`nAssignIdx` = M.`nIdx`
                LEFT JOIN `TBL_PROJECT` P ON P.`nIdx` = T.`nProjectIdx`
                WHERE     M.`nDeptIdx` = {$nDeptIdx} AND M.`emUse` = 'Y'
                GROUP BY  M.`nIdx`, M.`cName`, M.`cPosition`
                ORDER BY  M.`cName`, M.`nIdx`
            " );
        } catch (Exception $e) {
            return [];
        }

        $aResult = [];
        foreach (( is_array( $aList ) ? $aList : [] ) As $aRow) {
            foreach ([ 'nIdx', 'nTodo', 'nDoing', 'nHold', 'nOverdue', 'nWeekDone' ] As $cKey) {
                $aRow[$cKey] = intval( $aRow[$cKey] );
            }
            $aResult[] = $aRow;
        }

        return $aResult;
    }

    /**
     * 최근 완료된 업무 (요약 공개 업무만, dtDone >= $dtFrom, 최근 완료 순)
     * $nDeptIdx = 0 이면 전체, 아니면 담당자 현재 부서 기준
     */
    public function getRecentDone( int $nDeptIdx, String $dtFrom, int $nLimit ) : Array
    {
        $nLimit  = max( 1, $nLimit );
        $cFrom   = $this->connection()->escapeString( $dtFrom );
        $cDept   = $nDeptIdx > 0 ? "AND A.`nDeptIdx` = {$nDeptIdx}" : '';

        try {
            $aList = $this->connection()->getAll( $this->selectSql()."
                WHERE     T.`emStatus` = 'DONE'
                  AND     T.`dtDone` >= '{$cFrom}'
                  AND     ".$this->summaryCond()."
                  {$cDept}
                ORDER BY  T.`dtDone` DESC, T.`nIdx` DESC
                LIMIT     {$nLimit}
            " );
        } catch (\Throwable $e) {
            return [];
        }

        return is_array( $aList ) ? $aList : [];
    }

    /**
     * 대시보드·ajax 공통 : 최근 7일 완료 업무 10건을 화면용 행으로 만든다 (시간 표시·링크 여부를 서버에서 한 번에 계산)
     * 각 행 : nIdx, cTitle, cProjectName, cAssignName, cAssignDeptName, dtDone, cTime, bLink
     */
    public function getRecentDoneRows( int $nDeptIdx, Array $aMember ) : Array
    {
        $aRows   = [];
        $dToday  = date( 'Y-m-d' );

        foreach ($this->getRecentDone( $nDeptIdx, date( 'Y-m-d H:i:s', strtotime( '-7 days' ) ), 10 ) As $aTask) {
            $dtDone = (string) $aTask['dtDone'];
            $aRows[] = [
                'nIdx'            => intval( $aTask['nIdx'] ),
                'cTitle'          => $aTask['cTitle'],
                'cProjectName'    => $aTask['cProjectName'],
                'cAssignName'     => $aTask['cAssignName'],
                'cAssignDeptName' => $aTask['cAssignDeptName'],
                'dtDone'          => $dtDone,
                'cTime'           => substr( $dtDone, 0, 10 ) == $dToday ? '오늘 '.substr( $dtDone, 11, 5 ) : str_replace( '-', '/', substr( $dtDone, 5, 5 ) ),
                'bLink'           => TaskPolicy::canView( $aTask, $aMember ),
            ];
        }

        return $aRows;
    }

    /**
     * 사용 중인 직원 한 명 (없거나 사용 안 함이면 null) : nIdx, cName, nDeptIdx, emLevel
     */
    public function getActiveMember( int $nMemberIdx ) : ?Array
    {
        if ($nMemberIdx < 1) {
            return null;
        }

        try {
            $aRow = $this->connection()->getRow( "
                SELECT `nIdx`, `cName`, `nDeptIdx`, `emLevel` FROM `TBL_MEMBER` WHERE `nIdx` = {$nMemberIdx} AND `emUse` = 'Y'
            " );
        } catch (Exception $e) {
            return null;
        }

        return is_array( $aRow ) ? $aRow : null;
    }

    /**
     * 그 사람 담당 요약 공개 업무 (미완료 전부 + 최근 30일 완료)
     * 정렬 : 미완료 먼저 → 마감일 빠른 순 (없음 마지막) → 최근 완료 순
     */
    public function getMemberSummary( int $nMemberIdx ) : Array
    {
        if ($nMemberIdx < 1) {
            return [];
        }

        $cLimit = date( 'Y-m-d H:i:s', strtotime( '-30 days' ) );

        try {
            $aList = $this->connection()->getAll( $this->selectSql()."
                WHERE     T.`nAssignIdx` = {$nMemberIdx}
                  AND     ".$this->summaryCond()."
                  AND     ( T.`emStatus` <> 'DONE' OR T.`dtDone` >= '{$cLimit}' )
                ORDER BY  ( T.`emStatus` = 'DONE' ), ( T.`dDue` IS NULL ), T.`dDue`, T.`dtDone` DESC, T.`nIdx`
                LIMIT     500
            " );
        } catch (Exception $e) {
            return [];
        }

        return is_array( $aList ) ? $aList : [];
    }

    /**
     * 프로젝트 칸반 : 상태별 업무 목록
     * 각 칸 nSort ASC, nIdx DESC / 완료 칸은 dtDone DESC 로 $nDoneLimit 건
     * 'nDoneTotal' 키에 완료 전체 건수(필터 적용)를 함께 돌려준다
     */
    public function getBoard( int $nProjectIdx, int $nAssignIdx, String $emPriority, int $nDoneLimit ) : Array
    {
        $aEmpty = [ 'TODO' => [], 'DOING' => [], 'HOLD' => [], 'DONE' => [], 'nDoneTotal' => 0 ];

        if ($nProjectIdx < 1) {
            return $aEmpty;
        }
        $aBoard     = $aEmpty;
        $nDoneLimit = max( 1, min( 500, $nDoneLimit ) );

        $cWhere = "T.`nProjectIdx` = {$nProjectIdx} AND T.`emDel` = 'N'";
        if ($nAssignIdx > 0) {
            $cWhere .= " AND T.`nAssignIdx` = {$nAssignIdx}";
        }
        if (isset( self::$aPriorityName[ $emPriority ] )) {
            $cWhere .= " AND T.`emPriority` = '{$emPriority}'";
        }

        try {
            foreach ([ 'TODO', 'DOING', 'HOLD' ] As $emStatus) {
                $aList = $this->connection()->getAll( $this->selectSql()."
                    WHERE     {$cWhere} AND T.`emStatus` = '{$emStatus}'
                    ORDER BY  T.`nSort` ASC, T.`nIdx` DESC
                    LIMIT     500
                " );
                $aBoard[$emStatus] = is_array( $aList ) ? $aList : [];
            }

            $aList = $this->connection()->getAll( $this->selectSql()."
                WHERE     {$cWhere} AND T.`emStatus` = 'DONE'
                ORDER BY  T.`dtDone` DESC, T.`nIdx` DESC
                LIMIT     {$nDoneLimit}
            " );
            $aBoard['DONE'] = is_array( $aList ) ? $aList : [];

            $aRow = $this->connection()->getRow( "
                SELECT COUNT(*) AS `nCnt` FROM `TBL_TASK` T
                WHERE  {$cWhere} AND T.`emStatus` = 'DONE'
            " );
            $aBoard['nDoneTotal'] = is_array( $aRow ) ? intval( $aRow['nCnt'] ) : 0;
        } catch (Exception $e) {
            return $aEmpty;
        }

        return $aBoard;
    }

    /**
     * 칸 안 순서 저장 : $aIdx 순서대로 nSort = 위치 × 10
     * 그 프로젝트·그 상태의 (삭제 안 된) 업무만 반영하고 나머지 번호는 무시
     */
    public function reorder( int $nProjectIdx, String $emStatus, Array $aIdx ) : void
    {
        if ($nProjectIdx < 1 || !isset( self::$aStatusName[ $emStatus ] )) {
            return;
        }

        $nPos  = 0;
        $aSeen = [];
        foreach ($aIdx As $vIdx) {
            $nIdx = intval( $vIdx );
            if ($nIdx < 1 || isset( $aSeen[$nIdx] )) {
                continue;
            }
            $aSeen[$nIdx] = true;
            $nPos++;
            $nSort = $nPos * 10;

            $this->connection()->query( "
                UPDATE `TBL_TASK` SET `nSort` = {$nSort}
                WHERE `nIdx` = {$nIdx} AND `nProjectIdx` = {$nProjectIdx} AND `emStatus` = '{$emStatus}' AND `emDel` = 'N'
            " );
        }
    }
}
