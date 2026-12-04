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
}
