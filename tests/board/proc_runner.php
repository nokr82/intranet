<?php
// board_proc_test.php 가 별도 프로세스로 실행하는 도우미 (컨트롤러가 exit 하므로)
require __DIR__.'/../../vendor/autoload.php';

use App\TplViewClass;
use App\board\BoardController;
use App\board\BoardModel;
use App\board\PostModel;
use App\board\CommentModel;
use App\board\PollModel;

$cScenario = $argv[1];

$_SERVER['REQUEST_METHOD'] = 'POST';
$_COOKIE['cCsrf'] = $_POST['_token'] = str_repeat( 'a', 32 );

$GLOBALS['aCall'] = [];
register_shutdown_function(function () {
    echo "\n[calls:".implode( ',', $GLOBALS['aCall'] )."]";
});

$oBoardModel = new class extends BoardModel {
    public function __construct() {}
    public function getBoard( $n ) { return [ 'nIdx' => 1, 'emFile' => 'Y', 'emComment' => 'Y' ]; }
    public function canRead( $a, $b ) : bool { return true; }
};
$oPostModel = new class extends PostModel {
    public function __construct() {}
    public function getPost( $n ) { return [ 'nIdx' => 3, 'nBoardIdx' => 1, 'nMemberIdx' => 7, 'emNotice' => 'N' ]; }
    public function getFiles( int $n ) : Array { return [ ['nIdx'=>11], ['nIdx'=>12], ['nIdx'=>13], ['nIdx'=>14], ['nIdx'=>15] ]; }
    public function updatePost( int $n, Array $a ) : bool { $GLOBALS['aCall'][] = 'update'; return $GLOBALS['cScenario'] !== 'update_fail'; }
    public function deleteFile( int $a, int $b ) : String { $GLOBALS['aCall'][] = 'deleteFile'; return ''; }
    public function recountFile( int $n ) : void {}
    public function insertFile( int $a, String $b, String $c, int $d ) : bool { return true; }
};
$oCommentModel = new class extends CommentModel {
    public function __construct() {}
    public function insertComment( int $a, int $b, String $c ) : bool { return false; }
};

// 첨부는 CLI 에서 업로드를 흉내낼 수 없어 수집 단계만 대체
$oController = new class extends BoardController {
    public function __construct() {}
    public function setUp( array $aProp ) { foreach ($aProp As $k => $v) { $this->$k = $v; } }
    protected function collectUploads( Array $aConf ) : Array
    {
        return $GLOBALS['cScenario'] === 'file_limit' ? array_fill( 0, 2, [ 'name' => 'a.txt', 'tmp_name' => '', 'size' => 1 ] ) : [];
    }
};
$oController->setUp([
    'viewClass'     => new TplViewClass(),
    'oBoardModel'   => $oBoardModel,
    'oPostModel'    => $oPostModel,
    'oCommentModel' => $oCommentModel,
    'oPollModel'    => new class extends PollModel { public function __construct() {} },
    'aMember'       => [ 'nIdx' => 7, 'emLevel' => 'USER' ],
    'cFileDir'      => sys_get_temp_dir().'/intranet_test_none/',
]);

$_POST['nIdx']      = '3';
$_POST['nPostIdx']  = '3';
$_POST['cTitle']    = '제목';
$_POST['txContent'] = '본문';

if ($cScenario === 'update_fail') {
    $_POST['aFileDel'] = [ '11' ];
    $oController->writeProc();
}
if ($cScenario === 'file_limit') {
    $_POST['aFileDel'] = [ '999', '11', '11' ];   // 남의 번호 + 중복 : 실제 삭제는 1개
    $oController->writeProc();
}
if ($cScenario === 'file_ok') {
    $_POST['aFileDel'] = [ '11' ];
    $oController->writeProc();
}
if ($cScenario === 'too_long') {
    $_POST['txContent'] = str_repeat( 'a', 5 * 1024 * 1024 + 1 );
    $oController->writeProc();
}
if ($cScenario === 'comment_fail') {
    $oController->commentProc();
}
