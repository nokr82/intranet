<?php
namespace App\task;

use App\Model As models;
use Exception;

/**
 * 업무 프로젝트 (TBL_PROJECT)
 * 볼 수 있는 범위 · 수정 권한은 TaskPolicy 가 판정한다 (여기서는 목록을 미리 걸러내기만 함)
 */
Class ProjectModel extends models
{
    public function __construct()
    {
    }

    /**
     * 프로젝트 하나 (삭제 포함, 없으면 null)
     */
    public function getProject( int $nIdx ) : ?Array
    {
        if ($nIdx < 1) {
            return null;
        }

        $aRow = $this->connection()->getRow( "
            SELECT * FROM `TBL_PROJECT` WHERE `nIdx` = {$nIdx}
        " );

        return is_array( $aRow ) ? $aRow : null;
    }

    /**
     * 볼 수 있는 프로젝트 목록
     * cFilter : 'OPEN' 진행 중 / 'CLOSE' 종료
     * 각 행에 nTotal(삭제 업무 제외 전체), nDone(완료) 포함
     */
    public function getList( Array $aMember, String $cFilter ) : Array
    {
        $oDB      = $this->connection();
        $cClose   = $cFilter == 'CLOSE' ? 'Y' : 'N';
        $nDeptIdx = intval( $aMember['nDeptIdx'] ?? 0 );

        // 목록 미리 거르기 (TaskPolicy::canViewProject 와 같은 규칙, 아래에서 한 번 더 판정)
        $cScope = '';
        if (( $aMember['emLevel'] ?? '' ) != 'ADMIN') {
            $cScope = " AND ( P.`emScope` = 'COMPANY' OR ( P.`emScope` = 'DEPT' AND P.`nDeptIdx` = {$nDeptIdx} AND {$nDeptIdx} > 0 ) ) ";
        }

        try {
            $aList = $oDB->getAll( "
                SELECT    P.*, M.`cName` AS `cMemberName`, D.`cName` AS `cDeptName`,
                          ( SELECT COUNT(*) FROM `TBL_TASK` T WHERE T.`nProjectIdx` = P.`nIdx` AND T.`emDel` = 'N' ) AS `nTotal`,
                          ( SELECT COUNT(*) FROM `TBL_TASK` T WHERE T.`nProjectIdx` = P.`nIdx` AND T.`emDel` = 'N' AND T.`emStatus` = 'DONE' ) AS `nDone`
                FROM      `TBL_PROJECT` P
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = P.`nMemberIdx`
                LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = P.`nDeptIdx`
                WHERE     P.`emDel` = 'N' AND P.`emClose` = '{$cClose}' {$cScope}
                ORDER BY  P.`nIdx` DESC
                LIMIT     500
            " );
        } catch (Exception $e) {
            return [];
        }

        $aResult = [];
        foreach (( is_array( $aList ) ? $aList : [] ) As $aRow) {
            if (TaskPolicy::canViewProject( $aRow, $aMember )) {
                $aResult[] = $aRow;
            }
        }

        return $aResult;
    }

    /**
     * 부서 현황용 프로젝트 진행률
     * 그 부서의 부서 프로젝트 + 그 부서원(사용 중)이 담당한 요약 공개 업무가 있는 전사 프로젝트 (종료·삭제 제외)
     * 각 행 : P.* , nTotal(삭제 업무 제외 전체), nDone(완료)
     */
    public function getDeptProgress( int $nDeptIdx ) : Array
    {
        if ($nDeptIdx < 1) {
            return [];
        }

        try {
            $aList = $this->connection()->getAll( "
                SELECT    P.`nIdx`, P.`cName`, P.`emScope`, P.`nDeptIdx`, P.`emDel`,
                          ( SELECT COUNT(*) FROM `TBL_TASK` T WHERE T.`nProjectIdx` = P.`nIdx` AND T.`emDel` = 'N' ) AS `nTotal`,
                          ( SELECT COUNT(*) FROM `TBL_TASK` T WHERE T.`nProjectIdx` = P.`nIdx` AND T.`emDel` = 'N' AND T.`emStatus` = 'DONE' ) AS `nDone`
                FROM      `TBL_PROJECT` P
                WHERE     P.`emDel` = 'N' AND P.`emClose` = 'N'
                  AND     (
                              ( P.`emScope` = 'DEPT' AND P.`nDeptIdx` = {$nDeptIdx} )
                           OR ( P.`emScope` = 'COMPANY' AND EXISTS (
                                  SELECT 1
                                  FROM   `TBL_TASK` T2
                                  JOIN   `TBL_MEMBER` M2 ON M2.`nIdx` = T2.`nAssignIdx`
                                  WHERE  T2.`nProjectIdx` = P.`nIdx` AND T2.`emDel` = 'N'
                                    AND  M2.`nDeptIdx` = {$nDeptIdx} AND M2.`emUse` = 'Y'
                              ) )
                          )
                ORDER BY  P.`emScope` = 'COMPANY', P.`nIdx` DESC
                LIMIT     200
            " );
        } catch (Exception $e) {
            return [];
        }

        $aResult = [];
        foreach (( is_array( $aList ) ? $aList : [] ) As $aRow) {
            $aRow['nIdx']   = intval( $aRow['nIdx'] );
            $aRow['nTotal'] = intval( $aRow['nTotal'] );
            $aRow['nDone']  = intval( $aRow['nDone'] );
            $aResult[] = $aRow;
        }

        return $aResult;
    }

    /**
     * 프로젝트 등록·수정 → 번호 (실패 0)
     * nIdx = 0 : 등록 (aParam : cName, txDesc, emScope / nDeptIdx = 작성자 부서)
     * nIdx > 0 : 이름·설명만 수정 (범위·부서는 그대로)
     */
    public function save( Array $aMember, int $nIdx, Array $aParam ) : int
    {
        $oDB = $this->connection();

        if ($nIdx > 0) {
            $bResult = $oDB->update( 'TBL_PROJECT', [
                'param' => [
                    'cName'    => $aParam['cName'],
                    'txDesc'   => $aParam['txDesc'],
                    'dtUpdate' => date( 'Y-m-d H:i:s' ),
                ],
                'where' => [ 'nIdx' => $nIdx ],
            ] );

            return $bResult ? $nIdx : 0;
        }

        $cScope   = ( $aParam['emScope'] ?? '' ) == 'COMPANY' ? 'COMPANY' : 'DEPT';
        $nDeptIdx = $cScope == 'DEPT' ? intval( $aMember['nDeptIdx'] ?? 0 ) : 0;

        // 부서 프로젝트인데 부서가 없으면 아무도 못 보는 프로젝트가 되므로 막음
        if ($cScope == 'DEPT' && $nDeptIdx < 1) {
            return 0;
        }

        $bResult = $oDB->insert( 'TBL_PROJECT', [
            'nMemberIdx' => intval( $aMember['nIdx'] ),
            'emScope'    => $cScope,
            'nDeptIdx'   => $nDeptIdx,
            'cName'      => $aParam['cName'],
            'txDesc'     => $aParam['txDesc'],
            'dtDate'     => date( 'Y-m-d H:i:s' ),
        ] );

        return $bResult ? intval( $oDB->getLastNo() ) : 0;
    }

    /**
     * 종료 / 진행 중으로 되돌리기
     */
    public function setClose( int $nIdx, String $emClose ) : bool
    {
        if ($nIdx < 1) {
            return false;
        }

        return $this->connection()->update( 'TBL_PROJECT', [
            'param' => [ 'emClose' => $emClose == 'Y' ? 'Y' : 'N', 'dtUpdate' => date( 'Y-m-d H:i:s' ) ],
            'where' => [ 'nIdx' => $nIdx ],
        ] );
    }

    /**
     * 삭제 (논리 삭제)
     */
    public function removeProject( int $nIdx ) : bool
    {
        if ($nIdx < 1) {
            return false;
        }

        return $this->connection()->update( 'TBL_PROJECT', [
            'param' => [ 'emDel' => 'Y', 'dtUpdate' => date( 'Y-m-d H:i:s' ) ],
            'where' => [ 'nIdx' => $nIdx ],
        ] );
    }
}
