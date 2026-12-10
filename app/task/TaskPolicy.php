<?php
namespace App\task;

/**
 * 업무 관리 권한·지연 판정 (DB 를 쓰지 않는 순수 함수 모음)
 *
 * 개인 할 일
 *   나만 보기 : 본인만 (관리자도 못 봄)
 *   부서 공개 : 작성자 부서원 + 관리자 (열람만, 상태 변경은 본인만)
 * 프로젝트 업무
 *   전사 프로젝트 : 전 직원 열람·상태 변경
 *   부서 프로젝트 : 해당 부서원 + 관리자
 *   수정 : 작성자 · 담당자 · 관리자 / 삭제 : 작성자 · 관리자
 *   종료된 프로젝트 : 내용 수정·첨부 올리기·삭제 불가 (상태 변경은 "내 할 일" 정리를 위해 허용)
 * 요약 : 나만 보기와 삭제된 것을 뺀 모든 업무는 전 직원에게 건수로 공개
 */
Class TaskPolicy
{
    /**
     * 관리자 여부
     */
    private static function isAdmin( Array $aMember ) : bool
    {
        return isset( $aMember['emLevel'] ) && $aMember['emLevel'] == 'ADMIN';
    }

    /**
     * 업무에 붙은 프로젝트 정보 (개인 할 일이면 null)
     */
    public static function projectOf( Array $aTask ) : ?Array
    {
        $nProjectIdx = intval( $aTask['nProjectIdx'] ?? 0 );
        if ($nProjectIdx == 0) {
            return null;
        }

        return [
            'nIdx'     => $nProjectIdx,
            'emScope'  => $aTask['emProjectScope'] ?? null,
            'nDeptIdx' => $aTask['nProjectDeptIdx'] ?? null,
            'emDel'    => $aTask['emProjectDel'] ?? null,
        ];
    }

    /**
     * 종료된 프로젝트의 업무인지
     */
    private static function isClosed( Array $aTask ) : bool
    {
        return self::projectOf( $aTask ) !== null && ( $aTask['emProjectClose'] ?? 'N' ) == 'Y';
    }

    /**
     * 프로젝트 열람 : 삭제면 불가, 관리자 가능, 전사는 모두, 부서는 같은 부서원만
     * (부서가 0 인 부서 프로젝트는 관리자 외 아무도 못 봄)
     */
    public static function canViewProject( Array $aProject, Array $aMember ) : bool
    {
        if (( $aProject['emDel'] ?? 'N' ) == 'Y') {
            return false;
        }
        if (self::isAdmin( $aMember )) {
            return true;
        }
        if (( $aProject['emScope'] ?? '' ) == 'COMPANY') {
            return true;
        }
        if (( $aProject['emScope'] ?? '' ) == 'DEPT') {
            $nDeptIdx = intval( $aProject['nDeptIdx'] ?? 0 );
            return $nDeptIdx > 0 && $nDeptIdx == intval( $aMember['nDeptIdx'] ?? 0 );
        }

        return false;
    }

    /**
     * 프로젝트 안에서 업무 등록·드래그 : 열람 규칙과 같음
     */
    public static function canEditProject( Array $aProject, Array $aMember ) : bool
    {
        return self::canViewProject( $aProject, $aMember );
    }

    /**
     * 프로젝트 이름·설명 수정, 종료, 삭제 : 만든 사람 또는 관리자 (삭제된 건 불가)
     */
    public static function canManageProject( Array $aProject, Array $aMember ) : bool
    {
        if (( $aProject['emDel'] ?? 'N' ) == 'Y') {
            return false;
        }

        return self::isAdmin( $aMember )
            || intval( $aProject['nMemberIdx'] ?? 0 ) == intval( $aMember['nIdx'] ?? -1 );
    }

    /**
     * 나만 보기 업무 여부 (개인 할 일 + 부서 공개 아님)
     */
    public static function isPrivate( Array $aTask ) : bool
    {
        return intval( $aTask['nProjectIdx'] ?? 0 ) == 0 && ( $aTask['emShare'] ?? 'N' ) == 'N';
    }

    /**
     * 전 직원 요약에 포함할지 : 삭제 아님 + 나만 보기 아님 + (프로젝트면 프로젝트 삭제 아님)
     */
    public static function canSummary( Array $aTask ) : bool
    {
        if (( $aTask['emDel'] ?? 'N' ) == 'Y') {
            return false;
        }
        if (self::isPrivate( $aTask )) {
            return false;
        }
        $aProject = self::projectOf( $aTask );
        if ($aProject !== null && $aProject['emDel'] == 'Y') {
            return false;
        }

        return true;
    }

    /**
     * 업무 열람
     */
    public static function canView( Array $aTask, Array $aMember ) : bool
    {
        if (( $aTask['emDel'] ?? 'N' ) == 'Y') {
            return false;
        }

        $aProject = self::projectOf( $aTask );
        if ($aProject !== null) {
            return self::canViewProject( $aProject, $aMember );
        }

        // 개인 할 일 : 본인은 항상
        if (intval( $aTask['nMemberIdx'] ?? 0 ) == intval( $aMember['nIdx'] ?? -1 )) {
            return true;
        }
        if (( $aTask['emShare'] ?? 'N' ) != 'Y') {
            return false;
        }
        if (self::isAdmin( $aMember )) {
            return true;
        }
        $nDeptIdx = intval( $aTask['nAssignDeptIdx'] ?? 0 );

        return $nDeptIdx > 0 && $nDeptIdx == intval( $aMember['nDeptIdx'] ?? 0 );
    }

    /**
     * 작성자 · 담당자 · 관리자 인지
     */
    private static function isOwnerOrAssignee( Array $aTask, Array $aMember ) : bool
    {
        $nMemIdx = intval( $aMember['nIdx'] ?? -1 );

        return self::isAdmin( $aMember )
            || intval( $aTask['nMemberIdx'] ?? 0 ) == $nMemIdx
            || intval( $aTask['nAssignIdx'] ?? 0 ) == $nMemIdx;
    }

    /**
     * 내용 수정 : 열람 가능 + (작성자 · 담당자 · 관리자)
     */
    public static function canEdit( Array $aTask, Array $aMember ) : bool
    {
        return !self::isClosed( $aTask ) && self::canView( $aTask, $aMember ) && self::isOwnerOrAssignee( $aTask, $aMember );
    }

    /**
     * 상태 변경(드래그) : 개인은 본인만, 프로젝트는 프로젝트 편집 권한
     */
    public static function canMove( Array $aTask, Array $aMember ) : bool
    {
        if (( $aTask['emDel'] ?? 'N' ) == 'Y') {
            return false;
        }

        $aProject = self::projectOf( $aTask );
        if ($aProject !== null) {
            return self::canEditProject( $aProject, $aMember );
        }

        return intval( $aTask['nMemberIdx'] ?? 0 ) == intval( $aMember['nIdx'] ?? -1 );
    }

    /**
     * 첨부 올리기 : 내용 수정 또는 상태 변경 권한
     */
    public static function canAttach( Array $aTask, Array $aMember ) : bool
    {
        return !self::isClosed( $aTask ) && ( self::canEdit( $aTask, $aMember ) || self::canMove( $aTask, $aMember ) );
    }

    /**
     * 업무 삭제 : 열람 가능 + (작성자 · 관리자)
     */
    public static function canDelete( Array $aTask, Array $aMember ) : bool
    {
        return self::canView( $aTask, $aMember )
            && ( self::isAdmin( $aMember ) || intval( $aTask['nMemberIdx'] ?? 0 ) == intval( $aMember['nIdx'] ?? -1 ) );
    }

    /**
     * 첨부 삭제 : 열람 가능 + (올린 사람 · 업무 작성자 · 관리자)
     */
    public static function canDeleteFile( Array $aTask, Array $aFile, Array $aMember ) : bool
    {
        $nMemIdx = intval( $aMember['nIdx'] ?? -1 );

        return !self::isClosed( $aTask ) && self::canView( $aTask, $aMember )
            && ( self::isAdmin( $aMember )
                || intval( $aFile['nMemberIdx'] ?? 0 ) == $nMemIdx
                || intval( $aTask['nMemberIdx'] ?? 0 ) == $nMemIdx );
    }

    /**
     * 댓글 삭제 : 열람 가능 + (댓글 작성자 · 관리자)
     */
    public static function canDeleteComment( Array $aTask, Array $aComment, Array $aMember ) : bool
    {
        return self::canView( $aTask, $aMember )
            && ( self::isAdmin( $aMember ) || intval( $aComment['nMemberIdx'] ?? 0 ) == intval( $aMember['nIdx'] ?? -1 ) );
    }

    /**
     * 지연 여부 : 마감일이 오늘(Y-m-d) 보다 이전 + 상태가 TODO/DOING
     * (보류·완료·마감 없음은 지연 아님)
     */
    public static function isOverdue( Array $aTask, String $dToday ) : bool
    {
        $dDue = $aTask['dDue'] ?? null;
        if ($dDue === null || $dDue === '') {
            return false;
        }
        if (!in_array( $aTask['emStatus'] ?? '', [ 'TODO', 'DOING' ], true )) {
            return false;
        }

        return $dDue < $dToday;
    }
}
