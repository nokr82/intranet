<?php
namespace DB;

use mysqli;
use Exception;

/**
 * DB 처리 클래스 (꿀파일 MySQLiClass 구조 동일)
 *
 * 사용 예
 *   $this->connection('slave')->getRow( $sQuery );
 *   $this->connection('master')->insert( 'TBL_MEMBER', [ 'cUserId' => 'hong' ] );
 *   $this->connection('master')->update( 'TBL_MEMBER', [ 'param' => [...], 'where' => [ 'nIdx' => 1 ] ] );
 *
 * ※ 쿼리에 사용자 입력을 넣을 때는 반드시 escapeString() 또는 intval() 처리
 */
Class MySQLiClass
{
    protected static $master;
    protected static $slave;
    protected static $cErrorMsg;

    protected $oDB        = null;
    public $autoReconnect = true;
    public $bDebugMode    = false;
    protected $_lastQuery = '';
    public $strHost = '';

    public function __construct()
    {
        $this->connection();
    }

    /**
     * 디비 정보 세팅
     * - 접속 도메인별로 DB 를 나눔
     * - 회사별 설치 시 default 항목만 그 회사 DB 정보로 바꾸면 됨
     */
    public function getDbInfo( $type='slave' )
    {
        $dInfo = '';

        $cHostName = isset($_SERVER['HTTP_HOST']) && !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
        // 가끔 대문자로 들어오는 url때문에 + 포트 제거 (dev.intranet.local:8080 → dev.intranet.local)
        $cHostName = strtolower( preg_replace('/:\d+$/', '', $cHostName) );

        /**
         * 콘솔(cron)에서 실행 시 처리를 위한 코드
         * php xxx.php dev  → 개발 디비
         * php xxx.php real → 실 서버 디비
         */
        if (isset($_SERVER['argv'][1]) && !empty($_SERVER['argv'][1]) && in_array($_SERVER['argv'][1], [ 'dev', 'real' ])) {
            $cHostName = $_SERVER['argv'][1] == 'real' ? 'real' : 'dev.intranet.local';
        }

        switch ($cHostName) {
            // 개발 서버 : php74-fpm 컨테이너 → 같은 도커 네트워크(devnet)의 intranet-db 컨테이너
            case 'dev.intranet.local' :
                $aConf = [
                    'master' => [ 'cHost' => 'intranet-db', 'cUser' => 'intranet', 'cPwd' => 'intranet_dev_pw', 'cDbName' => 'intranet', 'cPort' => '3306' ],
                    'slave'  => [
                                    [ 'cHost' => 'intranet-db', 'cUser' => 'intranet', 'cPwd' => 'intranet_dev_pw', 'cDbName' => 'intranet', 'cPort' => '3306' ],
                        ],
                ];
            break;

            // 실 서버 (회사별 설치 시 여기를 수정)
            default :
                $aConf = [
                    'master' => [ 'cHost' => '127.0.0.1', 'cUser' => 'intranet', 'cPwd' => 'CHANGE_ME', 'cDbName' => 'intranet', 'cPort' => '3306' ],
                    'slave'  => [
                                    [ 'cHost' => '127.0.0.1', 'cUser' => 'intranet', 'cPwd' => 'CHANGE_ME', 'cDbName' => 'intranet', 'cPort' => '3306' ],
                        ],
                ];
        }

        if (isset($aConf[$type])) {
            $dInfo = $aConf[$type];

            // slave 가 여러 대면 랜덤 분산
            if (isset($dInfo[0]) && is_array($dInfo[0])) {
                $dInfo = $dInfo[ array_rand($dInfo) ];
            }
        }

        return $dInfo;
    }

    // 접속 (같은 타입은 요청당 1회만 연결하고 재사용)
    public function connection( $cType='slave' )
    {
        if (!in_array($cType, [ 'master', 'slave' ])) {
            $cType = 'slave';
        }

        if (empty(self::$$cType)) {
            $aDB = $this->getDbInfo( $cType );

            if (is_array($aDB) && COUNT($aDB) > 0) {
                $this->strHost = $aDB['cHost'];

                try {
                    // mysqli 예외 모드 끄기 (PHP 8.1 부터 기본이 예외 모드 → 7.4 와 동작 통일)
                    mysqli_report(MYSQLI_REPORT_OFF);

                    // @ : 접속 실패 경고가 화면에 찍히면 이후 쿠키·리다이렉트 헤더가 전부 깨지므로 숨기고 로그로 남김
                    $oConn = @new mysqli( $aDB['cHost'], $aDB['cUser'], $aDB['cPwd'], $aDB['cDbName'], intval($aDB['cPort']) );

                    if ($oConn->connect_errno) {
                        error_log( '[ERROR] '.__FILE__.'::'.__LINE__.'  -  DB connect fail ('.$cType.' '.$aDB['cHost'].':'.$aDB['cPort'].') : '.$oConn->connect_error );
                        self::$cErrorMsg = 'DB 접속 실패';
                        $this->dbFail();
                    }
                    else {
                        $oConn->set_charset('utf8mb4');
                        $oConn->query("SET time_zone = '+09:00'");
                        self::$$cType = $oConn;
                    }
                } catch (Exception $e) {
                    error_log( '[ERROR] '.__FILE__.'::'.__LINE__.'  -  '.$e->getMessage() );
                }
            }
        }

        $this->oDB = $cType;

        return $this;
    }

    /**
     * DB 접속 실패 시 화면 처리
     * - 웹 : 500 안내 화면 후 종료 (DB 없이 진행하면 로그인·설정이 엉뚱하게 동작하므로 즉시 중단)
     * - 콘솔(cron) : 그냥 반환 → 호출한 쪽에서 getError() 로 확인
     * - 상세 원인(호스트·에러)은 화면에 보이지 않고 PHP 에러 로그에만 남김
     */
    protected function dbFail()
    {
        if (PHP_SAPI == 'cli') {
            return;
        }

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }

        echo '<!DOCTYPE html><html lang="ko"><head><meta charset="utf-8"><title>서비스 점검</title></head>'
           . '<body style="font-family:sans-serif;text-align:center;padding-top:80px;color:#555;">'
           . '<h2>데이터베이스에 연결할 수 없습니다.</h2><p>잠시 후 다시 시도하거나 관리자에게 문의해 주세요.</p>'
           . '</body></html>';
        exit;
    }

    /**
     * 에러 정보 확인
     */
    public function getError()
    {
        return self::$cErrorMsg;
    }

    /**
     * 트랜잭션 시작
     */
    public function transBegin()
    {
        if (in_array($this->oDB, [ 'master' ])) {
            $_this = self::${$this->oDB};
            $_this->query( 'SET AUTOCOMMIT=0' );
            $_this->query( 'START TRANSACTION' );
        }
    }

    /**
     * 커밋
     */
    public function transCommit()
    {
        if (in_array($this->oDB, [ 'master' ])) {
            $_this = self::${$this->oDB};
            $_this->query( 'COMMIT' );
            $this->transEnd();
        }
    }

    /**
     * 롤백
     */
    public function transRollback()
    {
        if (in_array($this->oDB, [ 'master' ])) {
            $_this = self::${$this->oDB};
            $_this->query( 'ROLLBACK' );
            $this->transEnd();
        }
    }

    /**
     * 트랜잭션 종료
     */
    public function transEnd()
    {
        if (in_array($this->oDB, [ 'master' ])) {
            $_this = self::${$this->oDB};
            $_this->query( 'SET AUTOCOMMIT=1' );
        }
    }

    public function getInstance( $cType )
    {
        return self::$$cType;
    }

    // escape
    public function escapeString( $cString )
    {
        $aResult = '';
        $cString = (string)$cString;   // 0 → "0"
        if ($cString !== '') {          // 타입까지 같은지 비교 (7.4·8 동일하게 동작)
            $_this = self::${$this->oDB};
            try {
                $aResult = mysqli_real_escape_string( $_this, $cString );
            } catch (Exception $e) {}
        }

        return $aResult;
    }

    // 입력
    public function insert( $cTableName='', $aData=[] )
    {
        if (is_array($aData) && COUNT($aData) > 0 && $cTableName != '') {
            $aFiled  = [];
            $aValues = [];

            foreach ($aData As $key => $value) {
                $aFiled[]  = '`'.trim( $key ).'`';
                // NULL 은 그대로 NULL 로 저장
                $aValues[] = $value === null ? 'NULL' : "'".$this->escapeString( trim( $value ) )."'";
            }

            if (COUNT($aFiled) > 0 && COUNT($aValues) > 0 && COUNT($aFiled) == COUNT($aValues)) {
                $sQuery = "INSERT INTO `{$cTableName}` (".implode( ',', $aFiled ).") VALUES (".implode( ',', $aValues ).")";
                $oPrepare = $this->query( $sQuery );

                return $oPrepare !== false ? true : false;
            }
            else {
                self::$cErrorMsg = '컬럼 수 불 일치';
                return false;
            }
        }
        else {
            self::$cErrorMsg = '테이블 명 혹은 조건절, 필드명 확인 요망';
            return false;
        }
    }

    // 업데이트 : [ 'param' => [ 컬럼 => 값 ], 'where' => [ 컬럼 => 값 ] ]
    public function update( $cTableName='', $aData=[] )
    {
        if ($cTableName != '' && is_array($aData) && isset($aData['where'], $aData['param']) && COUNT($aData['where']) > 0 && COUNT($aData['param']) > 0) {
            $sWhere = [];
            $cCols  = [];

            foreach ($aData['where'] As $key => $val) {
                $sWhere[] = " `{$key}` = '".$this->escapeString( $val )."' ";
            }

            foreach ($aData['param'] As $key => $val) {
                $cCols[] = $val === null ? " `{$key}` = NULL " : " `{$key}` = '".$this->escapeString( $val )."' ";
            }

            $sQuery = "UPDATE `{$cTableName}` SET ".implode( ', ', $cCols )." WHERE ".implode( ' AND ', $sWhere );
            $aResult = $this->query( $sQuery );

            return $aResult != false ? true : false;
        }
        else {
            self::$cErrorMsg = '변수 확인 요망';
            return false;
        }
    }

    // 삭제 : [ 'where' => [ 컬럼 => 값 ] ]  (조건 없는 전체 삭제는 막음)
    public function remove( $cTableName = '', $aData = Array() )
    {
        if ($cTableName != '' && is_array($aData) && isset($aData['where']) && COUNT($aData['where']) > 0) {
            $sWhere = [];

            foreach ($aData['where'] As $key => $val) {
                $sWhere[] = " `{$key}` = '".$this->escapeString($val)."' ";
            }

            $sQuery = "DELETE FROM `{$cTableName}` WHERE ".implode( ' AND ', $sWhere );
            $aResult = $this->query( $sQuery );

            return $aResult != false ? true : false;
        }
        else {
            self::$cErrorMsg = '조건절 누락 확인 요망';
            return false;
        }
    }

    // 마지막 실행 쿼리
    public function getLastQuery()
    {
        return $this->_lastQuery;
    }

    // 인젝션 패턴 또는 문자열 발견시 1 , 미발견시 0 리턴 (꿀파일 동일, 차단 대신 로그만 남김)
    public function injection($sql)
    {
        $flag = 0;

        # 문자열 검색
        $search = array("INFORMATION_SCHEMA","1=1--","1=1#","'1'='1","/**/"," sleep("," ASCII","/*!","EXTRACTVALUE","ELT(","GTID_SUBSET","VERSION(");
        foreach($search as $find){ if(stripos($sql, $find) !== false){ $flag = 1; break; } }

        # 인젝션 발견시 로그 저장
        if($flag == 1){
            error_log("[".date("Y-m-d H:i:s")."] SQL Injection ".(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'cli')."\n".$sql."\n\n", 3, sys_get_temp_dir()."/intranet_attack_sql_".date('Ymd').".log");
        }
        return $flag;
    }

    // 쿼리 실행
    public function query( $sQuery )
    {
        if ($sQuery != '') {
            $_this = self::${$this->oDB};

            if (!$_this) {
                self::$cErrorMsg = 'DB 미접속';
                return false;
            }

            if($this->injection($sQuery)){ return false; }

            $this->_lastQuery = $sQuery;

            if ($this->bDebugMode == true) {
                return false;
            }

            $stmt = $_this->query( $sQuery );

            if ($stmt != false) {
                return $stmt;
            }
            else {
                self::$cErrorMsg = $_this->error;
                error_log( '[DB ERROR] '.$_this->error.' :: '.$sQuery );
                return false;
            }
        }
        else {
            return false;
        }
    }

    // 1개 로우만 가져오기
    public function getRow( $sQuery )
    {
        $aResult = '';

        if ($sQuery != '') {
            $oPrepare = $this->query( $sQuery );

            if ($oPrepare !== false && $oPrepare !== true) {
                $aResult = $oPrepare->fetch_assoc();
                $oPrepare->close();
            }
        }

        return $aResult;
    }

    // 로우수 가져오기 : [ 'where' => [ 컬럼 => 값 ] ]
    public function getCount( $cTableName = '', $aData = [] )
    {
        if ($cTableName != '' && is_array($aData)) {
            $sWhere = '';

            if (isset($aData['where']) && count($aData['where']) > 0) {
                $aTemp = [];
                foreach ($aData['where'] As $key => $val) {
                    $aTemp[] = " `{$key}` = '".$this->escapeString( $val )."' ";
                }
                $sWhere = implode( 'AND', $aTemp );
            }

            $sQuery = "SELECT COUNT(1) As `nCnt` FROM `{$cTableName}` ";
            if ($sWhere != '') {
                $sQuery .= "WHERE ".$sWhere;
            }
            $oData = $this->getRow( $sQuery );
            return is_array($oData) ? intval($oData['nCnt']) : 0;
        }
        else {
            self::$cErrorMsg = '변수 누락 확인 요망';
            return false;
        }
    }

    // 배열로 키:값으로 반환
    public function getAll( $sQuery )
    {
        $aResult = [];

        if ($sQuery != '') {
            $oPrepare = $this->query( $sQuery );

            if ($oPrepare !== false && $oPrepare !== true) {
                while ($list = $oPrepare->fetch_assoc()) {
                    $aResult[] = $list;
                }
                $oPrepare->close();
            }
        }

        return $aResult;
    }

    // insert_id 가져오기
    public function getLastNo()
    {
        $bResult = '';

        $_this = self::${$this->oDB};
        try {
            $bResult = $_this->insert_id;
        } catch (Exception $e) {
        }

        return $bResult;
    }

}
