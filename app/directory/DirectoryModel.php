<?php
namespace App\directory;

use App\Model As models;
use Exception;

/**
 * 직원 디렉터리 조회 (TBL_MEMBER + TBL_DEPT)
 * - 사용 중(emUse=Y)인 직원만
 */
Class DirectoryModel extends models
{
    public function __construct()
    {
    }

    /**
     * 직원 목록
     * nDeptIdx : 부서 필터 (0 = 전체)
     * sKeyword : 이름·직급·담당 업무·연락처·이메일 검색어 (ProfilePolicy::cleanKeyword 로 정리된 값)
     * 정렬     : 부서 없음·사용 중지 부서는 맨 뒤, 그 외 부서 정렬 순서 → 이름
     */
    public function getMembers( int $nDeptIdx, String $sKeyword ) : Array
    {
        $oDB = $this->connection();

        $sWhere = '';
        if ($nDeptIdx > 0) {
            $sWhere .= " AND M.`nDeptIdx` = {$nDeptIdx} ";
        }
        if ($sKeyword != '') {
            // LIKE 특수문자(% _)도 글자 그대로 검색되도록 처리
            $sLike = $oDB->escapeString( addcslashes( $sKeyword, '%_' ) );
            $sWhere .= " AND ( M.`cName` LIKE '%{$sLike}%' OR M.`cPosition` LIKE '%{$sLike}%' OR M.`cDuty` LIKE '%{$sLike}%'
                              OR M.`cPhone` LIKE '%{$sLike}%' OR M.`cEmail` LIKE '%{$sLike}%' ) ";
        }

        $sQuery = "
            SELECT    M.`nIdx`, M.`cName`, M.`nDeptIdx`, M.`cPosition`, M.`cPhone`, M.`cEmail`,
                      M.`cDuty`, M.`cIntro`, M.`cPhoto`,
                      D.`cName` As `cDeptName`, D.`emUse` As `emDeptUse`
            FROM      `TBL_MEMBER` M
            LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = M.`nDeptIdx`
            WHERE     M.`emUse` = 'Y' {$sWhere}
            ORDER BY  (D.`nIdx` IS NULL OR D.`emUse` = 'N'), D.`nSort`, D.`nIdx`, M.`cName`
        ";

        try {
            return $this->connection()->getAll( $sQuery );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 사용 중인 직원 전체 수 ("전체 (N)" 표시용)
     */
    public function countActive() : int
    {
        $sData = $this->connection()->getRow( "SELECT COUNT(1) As `nCnt` FROM `TBL_MEMBER` WHERE `emUse` = 'Y'" );

        return is_array($sData) ? intval($sData['nCnt']) : 0;
    }
}
