<?php
namespace DB;

use mysqli;
use Exception;

/**
 * DB 처리 클래스 (꿀파일 MySQLiClass 구조 기반, DB 1개 사용)
 *
 * 사용 예
 *   $this->connection()->getRow( $sQuery );
 *   $this->connection()->insert( 'TBL_MEMBER', [ 'cUserId' => 'hong' ] );
 *   $this->connection()->update( 'TBL_MEMBER', [ 'param' => [...], 'where' => [ 'nIdx' => 1 ] ] );
 *
 * 접속 정보 : config/db.php (설치 마법사가 생성, git 에 올리지 않음)
 *
 * ※ 쿼리에 사용자 입력을 넣을 때는 반드시 escapeString() 또는 intval() 처리
 */
Class MySQLiClass
{
    protected static $oConn;          // 요청당 접속 1개를 모든 모델이 같이 씀
    protected static $cErrorMsg;

    public $bDebugMode    = false;
    protected $_lastQuery = '';

    public function __construct()
    {
        $this->connection();
    }

    /**
     * 접속 정보 (config/db.php)
     * return [ 'cHost', 'cUser', 'cPwd', 'cDbName', 'cPort' ]
     */
    public function getDbInfo() : Array
    {
        static $aConf = null;

        if ($aConf === null) {
            $cFile = dirname(__FILE__).'/../config/db.php';
            $aConf = is_file($cFile) ? include $cFile : [];
            $aConf = is_array($aConf) ? $aConf : [];
        }

        return $aConf;
    }

    /**
     * 접속 (요청당 1회만 연결하고 재사용)
     */
    public function connection()
    {
        if (empty(self::$oConn)) {
            $aDB = $this->getDbInfo();

            if (!isset($aDB['cHost'], $aDB['cUser'], $aDB['cPwd'], $aDB['cDbName'])) {
                error_log( '[ERROR] '.__FILE__.'::'.__LINE__.'  -  config/db.php 없음 또는 항목 누락' );
                self::$cErrorMsg = 'DB 설정 없음';
                $this->dbFail();
                return $this;
            }

            try {
                // mysqli 예외 모드 끄기 (PHP 8.1 부터 기본이 예외 모드 → 7.4 와 동작 통일)
                mysqli_report(MYSQLI_REPORT_OFF);

                // @ : 접속 실패 경고가 화면에 찍히면 이후 쿠키·리다이렉트 헤더가 전부 깨지므로 숨기고 로그로 남김
                $oConn = @new mysqli( $aDB['cHost'], $aDB['cUser'], $aDB['cPwd'], $aDB['cDbName'], intval( isset($aDB['cPort']) ? $aDB['cPort'] : 3306 ) );

                if ($oConn->connect_errno) {
                    error_log( '[ERROR] '.__FILE__.'::'.__LINE__.'  -  DB connect fail ('.$aDB['cHost'].') : '.$oConn->connect_error );
                    self::$cErrorMsg = 'DB 접속 실패';
                    $this->dbFail();
                }
                else {
                    $oConn->set_charset('utf8mb4');
                    $oConn->query("SET time_zone = '+09:00'");
                    self::$oConn = $oConn;
                }
            } catch (Exception $e) {
                error_log( '[ERROR] '.__FILE__.'::'.__LINE__.'  -  '.$e->getMessage() );
            }
        }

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
        self::$oConn->query( 'SET AUTOCOMMIT=0' );
        self::$oConn->query( 'START TRANSACTION' );
    }

    /**
     * 커밋
     */
    public function transCommit()
    {
        self::$oConn->query( 'COMMIT' );
        $this->transEnd();
    }

    /**
     * 롤백
     */
    public function transRollback()
    {
        self::$oConn->query( 'ROLLBACK' );
        $this->transEnd();
    }

    /**
     * 트랜잭션 종료
     */
    public function transEnd()
    {
        self::$oConn->query( 'SET AUTOCOMMIT=1' );
    }

    public function getInstance()
    {
        return self::$oConn;
    }

    // escape
    public function escapeString( $cString )
    {
        $aResult = '';

        // 반드시 문자열로 바꾼 뒤 === 로 비교
        // PHP 7.x 에서는 0 != '' 가 false (0 == '' 로 판단) → 숫자 0 이 빈 문자열로 바뀌는 버그가 있었음
        // (PHP 8 은 문자열 비교라 문제없음 → 7.4 서버에서만 재현)
        $cString = (string)$cString;

        if ($cString !== '') {
            $_this = self::$oConn;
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
            $_this = self::$oConn;

            if (!$_this) {
                self::$cErrorMsg = 'DB 미접속';
                return false;
            }

            // 의심 패턴은 로그만 남기고 실행 : 쿼리 전체를 검사하므로 막으면 평범한 글도 저장이 안 됨
            // (SQL 인젝션 방어는 escapeString() / intval() 이 담당)
            $this->injection($sQuery);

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

        $_this = self::$oConn;
        try {
            $bResult = $_this->insert_id;
        } catch (Exception $e) {
        }

        return $bResult;
    }

}
