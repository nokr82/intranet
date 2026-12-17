<?php
namespace App\task;

use App\chat\ChatModel;
use App\task\TaskModel;
use App\task\TaskPolicy;

/**
 * 업무 알림 (메신저 1:1 메시지) : 완료 · 담당자 지정 · 댓글
 * - 그 일을 한 사람 이름으로 메시지를 보냄 → 크롬 알림은 메신저 새 메시지 알림이 함께 처리
 * - 알림 실패는 업무 처리 결과에 영향을 주지 않음 (예외를 밖으로 던지지 않음)
 */
Class TaskNotifier
{
    /**
     * 완료 알림 보내기
     * $aTask   : TaskModel::getTask 결과 (cProjectName 포함)
     * $aMember : 완료한 사람 (로그인한 직원)
     * 반환     : 보낸 건수
     */
    public static function sendDone( Array $aTask, Array $aMember ) : int
    {
        try {
            $aTarget = ( new TaskModel() )->getNotifyIdx( intval( $aTask['nIdx'] ) );
        }
        catch (\Throwable $e) {
            return 0;
        }

        return self::send( $aTarget, $aMember, self::makeText( '✅', $aTask, '업무를 완료했습니다.' ) );
    }

    /**
     * 담당자로 지정됐음을 새 담당자에게 알림
     * $aMember : 지정한 사람
     */
    public static function sendAssign( Array $aTask, Array $aMember ) : int
    {
        $cText = '업무의 담당자로 지정했습니다.';
        if (!empty( $aTask['dDue'] )) {
            $cText .= ' (마감 '.$aTask['dDue'].')';
        }

        return self::send( [ $aTask['nAssignIdx'] ?? 0 ], $aMember, self::makeText( '📌', $aTask, $cText ) );
    }

    /**
     * 댓글 알림 : 담당자 + 작성자 (지금 그 업무를 볼 수 있는 사람만)
     * $aMember : 댓글 쓴 사람
     */
    public static function sendComment( Array $aTask, Array $aMember, String $cComment ) : int
    {
        try {
            $oTaskModel = new TaskModel();
            $aTarget    = [];

            foreach (self::commentTargets( $aTask, intval( $aMember['nIdx'] ) ) As $nTo) {
                $aTo = $oTaskModel->getActiveMember( $nTo );
                if ($aTo !== null && TaskPolicy::canView( $aTask, $aTo )) {
                    $aTarget[] = $nTo;
                }
            }
        }
        catch (\Throwable $e) {
            return 0;
        }

        return self::send( $aTarget, $aMember, self::makeText( '💬', $aTask, '업무에 댓글을 남겼습니다. : '.self::shorten( $cComment ) ) );
    }

    /**
     * 댓글 알림 후보 : 담당자 · 작성자 − 댓글 쓴 본인 (중복 제거)
     */
    public static function commentTargets( Array $aTask, int $nMe ) : Array
    {
        $aIdx = [ intval( $aTask['nAssignIdx'] ?? 0 ), intval( $aTask['nMemberIdx'] ?? 0 ) ];

        return array_values( array_unique( array_diff( $aIdx, [ 0, $nMe ] ) ) );
    }

    /**
     * 메시지 문구 : 아이콘 [프로젝트] "제목" 내용 링크
     * 링크는 항상 맨 끝 (크롬 알림이 맨 끝 링크를 눌렀을 때 열 주소로 씀)
     */
    public static function makeText( String $cIcon, Array $aTask, String $cText ) : String
    {
        $cProject = trim( (string)( $aTask['cProjectName'] ?? '' ) );

        return $cIcon.' ['.( $cProject !== '' ? $cProject : '개인' ).'] "'.$aTask['cTitle'].'" '.$cText
             . ' /task/view?nIdx='.intval( $aTask['nIdx'] );
    }

    /**
     * 댓글 앞부분만 (한 줄, 100자)
     */
    private static function shorten( String $cText ) : String
    {
        $cText = trim( (string)preg_replace( '/\s+/u', ' ', $cText ) );

        return mb_strlen( $cText ) > 100 ? mb_substr( $cText, 0, 100 ).'…' : $cText;
    }

    /**
     * 1:1 메시지 보내기 (본인·사용 안 함 제외, 중복 제거) → 보낸 건수
     */
    private static function send( Array $aTarget, Array $aMember, String $cText ) : int
    {
        $nSent = 0;

        try {
            $nMe     = intval( $aMember['nIdx'] );
            $aTarget = array_diff( array_map( 'intval', $aTarget ), [ 0, $nMe ] );
            if ($nMe < 1 || COUNT( $aTarget ) == 0) {
                return 0;
            }

            $oChatModel = new ChatModel();
            $aTarget    = $oChatModel->filterActiveMember( $aTarget );
        }
        catch (\Throwable $e) {
            return 0;
        }

        foreach ($aTarget As $nTo) {
            try {
                $nRoomIdx = $oChatModel->getOrCreateDirect( $nMe, intval( $nTo ) );
                if ($nRoomIdx < 1) {
                    continue;
                }
                if ($oChatModel->addMessage( $nRoomIdx, $nMe, 'TEXT', $cText ) > 0) {
                    $nSent++;
                }
            }
            catch (\Throwable $e) {
                // 이 사람은 건너뛰고 다음 사람 계속
            }
        }

        return $nSent;
    }
}
