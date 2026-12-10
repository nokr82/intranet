<?php
// 글·댓글 저장 처리 : php tests/board/board_proc_test.php
require __DIR__.'/../bootstrap.php';

function runBoard( string $cScenario ) : string
{
    return (string)shell_exec( escapeshellarg( PHP_BINARY ).' '.escapeshellarg( __DIR__.'/proc_runner.php' ).' '.$cScenario );
}
function has( string $cOut, string $cFind ) : bool { return strpos( $cOut, $cFind ) !== false; }

$c = runBoard('update_fail');
t_true( has( $c, '저장에 실패' ), '글 수정이 실패하면 알림' );
t_true( !has( $c, 'deleteFile' ), '글 수정이 실패하면 첨부를 지우지 않음' );

t_true( has( runBoard('comment_fail'), '저장에 실패' ), '댓글 저장이 실패하면 알림' );

$c = runBoard('file_limit');
t_true( has( $c, '5개까지' ), '가짜·중복 삭제 번호로는 첨부 제한을 넘을 수 없음' );
t_true( !has( $c, 'update' ), '제한 초과면 저장하지 않음' );

t_true( has( runBoard('file_ok'), 'update,deleteFile' ), '정상 수정은 저장 후 첨부 삭제' );

$c = runBoard('too_long');
t_true( has( $c, '5MB' ), '본문이 5MB 를 넘으면 용량 안내' );
