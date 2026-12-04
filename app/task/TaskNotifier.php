<?php
namespace App\task;

use App\chat\ChatModel;
use App\task\TaskModel;

/**
 * 업무 완료 알림 (메신저 1:1 메시지)
 * - 알림 대상에게 완료한 사람 이름으로 메시지를 보냄
 * - 알림 실패는 업무 상태 변경 결과에 영향을 주지 않음 (예외를 밖으로 던지지 않음)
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
        $nSent = 0;

        try {
            $nTaskIdx = intval( $aTask['nIdx'] );
            $nMe      = intval( $aMember['nIdx'] );
            if ($nTaskIdx < 1 || $nMe < 1) {
                return 0;
            }

            $oTaskModel = new TaskModel();
            $oChatModel = new ChatModel();

            // 받는 사람 : 알림 대상 − 본인 − 사용 안 함 (중복 제거)
            $aTarget = array_values( array_unique( array_diff( array_map( 'intval', $oTaskModel->getNotifyIdx( $nTaskIdx ) ), [ $nMe ] ) ) );
            if (COUNT( $aTarget ) == 0) {
                return 0;
            }
            $aTarget = $oChatModel->filterActiveMember( $aTarget );
            if (COUNT( $aTarget ) == 0) {
                return 0;
            }

            $cProject = isset( $aTask['cProjectName'] ) ? trim( (string)$aTask['cProjectName'] ) : '';
            $cText    = '✅ ['.( $cProject !== '' ? $cProject : '개인' ).'] "'.$aTask['cTitle'].'" 업무를 완료했습니다. '
                      . self::getBaseUrl().'/task/view?nIdx='.$nTaskIdx;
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

    /**
     * 현재 접속 주소 (scheme://host)
     * - HTTP_HOST 는 클라이언트가 정하는 헤더 → 허용 문자만 남김
     */
    protected static function getBaseUrl() : String
    {
        $bHttps = ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && strtolower( (string)$_SERVER['HTTP_X_FORWARDED_PROTO'] ) == 'https' )
               || ( isset( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] !== '' && strtolower( (string)$_SERVER['HTTPS'] ) != 'off' );
        $cHost  = isset( $_SERVER['HTTP_HOST'] ) ? preg_replace( '/[^A-Za-z0-9.:-]/', '', (string)$_SERVER['HTTP_HOST'] ) : '';

        return ( $bHttps ? 'https' : 'http' ).'://'.$cHost;
    }
}
