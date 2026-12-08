<?php
namespace App\mail;

/**
 * 메일 계정 요청 큐 : 인트라넷은 요청 파일만 떨어뜨리고, 서버(cron)가 읽어서 처리한다.
 */
class MailQueue
{
    /** @var string 큐 폴더 */
    private $cDir;

    public function __construct( string $cDir )
    {
        $this->cDir = rtrim($cDir, '/'.chr(92));
    }

    /**
     * 기본 큐 폴더 : 프로젝트 루트/mailqueue
     */
    public static function defaultDir() : string
    {
        return dirname(__DIR__, 2).'/mailqueue';
    }

    /** @var int 이 프로세스에서 마지막으로 쓴 시각(마이크로초) : 같은 마이크로초가 나와도 순서가 뒤집히지 않게 */
    private static $nLastUsec = 0;

    /**
     * 파일 이름 앞부분 : YmdHis_마이크로초(6자리) → 글자순 정렬 = 만든 순서 (같은 초 안의 del·add 순서 보장)
     * 같은 프로세스 안에서는 앞 값보다 반드시 커지도록 1 마이크로초씩 밀어준다.
     */
    private static function orderKey() : string
    {
        $aT    = explode(' ', microtime());
        $nUsec = (int)$aT[1] * 1000000 + (int)substr($aT[0], 2, 6);
        if ($nUsec <= self::$nLastUsec) {
            $nUsec = self::$nLastUsec + 1;
        }
        self::$nLastUsec = $nUsec;

        $nSec = intdiv($nUsec, 1000000);
        return date('YmdHis', $nSec).'_'.sprintf('%06d', $nUsec % 1000000);
    }

    /**
     * 계정 생성(add) / 사용 중지(del) 요청을 파일로 남긴다. 임시 파일에 쓴 뒤 rename 하므로 반쯤 쓴 파일이 읽히지 않는다.
     */
    public function request( string $cAction, string $cEmail ) : bool
    {
        if ($cAction !== 'add' && $cAction !== 'del') {
            return false;
        }
        // 개행·공백 등이 섞인 값은 FILTER_VALIDATE_EMAIL 에서 걸러진다
        if (filter_var($cEmail, FILTER_VALIDATE_EMAIL) === false || preg_match('/[\r\n]/', $cEmail)) {
            return false;
        }
        if (!is_dir($this->cDir) && !@mkdir($this->cDir, 0775, true) && !is_dir($this->cDir)) {
            return false;
        }

        $cJson = json_encode(['action' => $cAction, 'email' => $cEmail], JSON_UNESCAPED_SLASHES);
        if ($cJson === false) {
            return false;
        }

        try {
            $cName = self::orderKey().'_'.bin2hex(random_bytes(4));
        } catch (\Exception $e) {
            return false;
        }
        $cTmp   = $this->cDir.'/'.$cName.'.tmp';
        $cFinal = $this->cDir.'/'.$cName.'.json';

        if (file_put_contents($cTmp, $cJson, LOCK_EX) === false) {
            @unlink($cTmp);
            return false;
        }
        if (!@rename($cTmp, $cFinal)) {
            @unlink($cTmp);
            return false;
        }
        return true;
    }
}
