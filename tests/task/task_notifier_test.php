<?php
// 업무 알림 문구·대상 + 크롬 알림 변환 테스트 (DB 사용 안 함) : php tests/task/task_notifier_test.php
require __DIR__.'/../bootstrap.php';

use App\chat\ChatController;
use App\task\TaskNotifier;

$aTask = [ 'nIdx' => 12, 'cTitle' => '견적서', 'cProjectName' => '신규 거래처', 'nAssignIdx' => 3, 'nMemberIdx' => 5 ];

t_eq( TaskNotifier::commentTargets( $aTask, 9 ), [ 3, 5 ], '제3자 댓글 → 담당자·작성자' );
t_eq( TaskNotifier::commentTargets( $aTask, 3 ), [ 5 ], '담당자 댓글 → 작성자만' );
t_eq( TaskNotifier::commentTargets( [ 'nAssignIdx' => 5 ] + $aTask, 9 ), [ 5 ], '담당자 = 작성자면 한 번만' );
t_eq( TaskNotifier::commentTargets( [ 'nAssignIdx' => 0 ] + $aTask, 5 ), [], '담당자 없음 + 작성자 본인 → 없음' );

$cText = TaskNotifier::makeText( '📌', $aTask, '업무의 담당자로 지정했습니다.' );
t_eq( $cText, '📌 [신규 거래처] "견적서" 업무의 담당자로 지정했습니다. /task/view?nIdx=12', '담당자 지정 문구' );

$oController = new class extends ChatController {
    public function __construct() {}
    public function run( Array $aRow ) : Array { return $this->formatNotify( $aRow ); }
};
$aRow = [ 'nRoomIdx' => '7', 'nMsgIdx' => '99', 'nCnt' => '2', 'emRoomType' => 'DIRECT', 'cRoomName' => '', 'emType' => 'TEXT',
          'txContent' => $cText, 'cOrgName' => '', 'cName' => '김철수', 'cPosition' => '대리' ];

$aOut = $oController->run( $aRow );
t_eq( $aOut['cUrl'], '/task/view?nIdx=12', '업무 알림은 업무를 엶' );
t_eq( $aOut['cBody'], '📌 [신규 거래처] "견적서" 업무의 담당자로 지정했습니다.', '본문에서 링크 제거' );
t_eq( $aOut['cTitle'], '김철수 대리', '1:1 제목은 보낸 사람' );

$aOut = $oController->run( [ 'emRoomType' => 'GROUP', 'cRoomName' => '영업팀', 'txContent' => "안녕\n하세요" ] + $aRow );
t_eq( [ $aOut['cTitle'], $aOut['cBody'], $aOut['cUrl'] ], [ '영업팀', '김철수 대리 : 안녕 하세요', '/chat?nRoomIdx=7' ], '그룹방 알림' );

$aOut = $oController->run( [ 'emType' => 'IMAGE', 'txContent' => '' ] + $aRow );
t_eq( $aOut['cBody'], '사진', '이미지 메시지' );
