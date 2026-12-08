<?php
namespace App\board;

use App\func\DateUtil;

/**
 * 게시판 투표 판정 (DB 를 쓰지 않는 순수 함수 모음)
 *
 * 한 표라도 있으면 마감 일시만 바꿀 수 있고, 마감된 투표는 그것도 불가
 * 무기명 투표는 이름·회원번호를 결과에 담지 않음
 */
Class PollPolicy
{
    const MIN_ITEMS = 2;
    const MAX_ITEMS = 10;
    const MAX_NAME  = 100;

    /**
     * 글쓰기 화면의 투표 입력 → 저장용 값
     * aRaw     : aPollItem[], emPollMulti, emPollAnonymous, cPollEndDate, cPollEndTime
     * dtOldEnd : 저장돼 있던 마감 일시 (없으면 null)
     * return   : [ msg(정상이면 빈 문자열), items, emMulti, emAnonymous, dtEnd ]
     */
    public static function parseInput( Array $aRaw, ?String $dtOldEnd, String $dtNow ) : Array
    {
        $aResult = [
            'msg'         => '',
            'items'       => [],
            'emMulti'     => ($aRaw['emPollMulti'] ?? '') === 'Y' ? 'Y' : 'N',
            'emAnonymous' => ($aRaw['emPollAnonymous'] ?? '') === 'N' ? 'N' : 'Y',   // 기본 무기명
            'dtEnd'       => null,
        ];

        $vItems = $aRaw['aPollItem'] ?? [];
        foreach (is_array($vItems) ? $vItems : [] As $vName) {
            $cName = is_string($vName) ? trim($vName) : '';
            if ($cName !== '') {
                $aResult['items'][] = $cName;
            }
        }

        $nCnt = COUNT($aResult['items']);
        if ($nCnt < self::MIN_ITEMS || $nCnt > self::MAX_ITEMS) {
            $aResult['msg'] = '투표 후보는 '.self::MIN_ITEMS.'~'.self::MAX_ITEMS.'개를 입력해 주세요.';
            return $aResult;
        }
        foreach ($aResult['items'] As $cName) {
            if (mb_strlen($cName) > self::MAX_NAME) {
                $aResult['msg'] = '투표 후보는 '.self::MAX_NAME.'자 이하로 입력해 주세요.';
                return $aResult;
            }
        }
        if (COUNT( array_unique($aResult['items']) ) != $nCnt) {
            $aResult['msg'] = '같은 투표 후보가 있습니다.';
            return $aResult;
        }

        $aEnd = self::parseEnd( self::str($aRaw, 'cPollEndDate'), self::str($aRaw, 'cPollEndTime'), $dtOldEnd, $dtNow );
        $aResult['msg']   = $aEnd['msg'];
        $aResult['dtEnd'] = $aEnd['dtEnd'];

        return $aResult;
    }

    /**
     * 마감 날짜·시간 → [ msg, dtEnd ] (둘 다 비면 마감 없음)
     * 새로 정하는 마감은 지금보다 뒤, 저장돼 있던 값을 그대로 두는 것은 허용
     */
    public static function parseEnd( String $cDate, String $cTime, ?String $dtOldEnd, String $dtNow ) : Array
    {
        if ($cDate === '' && $cTime === '') {
            return [ 'msg' => '', 'dtEnd' => null ];
        }
        if (!DateUtil::isDate($cDate) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $cTime)) {
            return [ 'msg' => '투표 마감 날짜와 시간을 모두 입력해 주세요.', 'dtEnd' => null ];
        }

        $dtEnd = $cDate.' '.$cTime.':00';
        if ($dtEnd !== $dtOldEnd && strtotime($dtEnd) <= strtotime($dtNow)) {
            return [ 'msg' => '투표 마감은 지금보다 뒤여야 합니다.', 'dtEnd' => null ];
        }

        return [ 'msg' => '', 'dtEnd' => $dtEnd ];
    }

    /**
     * 마감 여부 : 직접 마감했거나 마감 일시가 지남
     */
    public static function isClosed( Array $aPoll, String $dtNow ) : bool
    {
        if (!empty($aPoll['dtClose'])) {
            return true;
        }
        return !empty($aPoll['dtEnd']) && strtotime($aPoll['dtEnd']) <= strtotime($dtNow);
    }

    /**
     * 저장된 투표와 입력이 같은지
     */
    public static function isSame( Array $aPoll, Array $aItemNames, Array $aNew ) : bool
    {
        return $aItemNames === $aNew['items']
            && $aPoll['emMulti'] === $aNew['emMulti']
            && $aPoll['emAnonymous'] === $aNew['emAnonymous']
            && (string)$aPoll['dtEnd'] === (string)$aNew['dtEnd'];
    }

    /**
     * 투표 선택 검사 → 오류 문구 (통과면 빈 문자열). 선택이 없으면 투표 취소
     */
    public static function checkChoice( Array $aPoll, Array $aValidIdx, Array $aChosen ) : String
    {
        if (COUNT( array_diff($aChosen, $aValidIdx) ) > 0) {
            return '후보를 확인해 주세요. 투표 내용이 바뀌었을 수 있으니 새로고침해 주세요.';
        }
        if ($aPoll['emMulti'] !== 'Y' && COUNT($aChosen) > 1) {
            return '하나만 선택할 수 있습니다.';
        }
        return '';
    }

    /**
     * 화면에 보낼 집계
     * aVotes : [ nItemIdx, nMemberIdx, cName, cPosition ]
     * return : [ items => [ nIdx, cName, nCnt, bMine, aVoters(이름 공개일 때만) ], nVoterCnt ]
     */
    public static function summarize( Array $aPoll, Array $aItems, Array $aVotes, int $nMyIdx ) : Array
    {
        $bPublic = ($aPoll['emAnonymous'] ?? 'Y') === 'N';
        $aMember = [];
        $aResult = [];

        foreach ($aItems As $aItem) {
            $aResult[ intval($aItem['nIdx']) ] = [ 'nIdx' => intval($aItem['nIdx']), 'cName' => $aItem['cName'], 'nCnt' => 0, 'bMine' => false, 'aVoters' => [] ];
        }

        foreach ($aVotes As $aVote) {
            $nItem = intval($aVote['nItemIdx']);
            if (!isset($aResult[$nItem])) {
                continue;
            }
            $aResult[$nItem]['nCnt']++;
            $aMember[ intval($aVote['nMemberIdx']) ] = true;

            if (intval($aVote['nMemberIdx']) == $nMyIdx) {
                $aResult[$nItem]['bMine'] = true;
            }
            if ($bPublic) {
                $aResult[$nItem]['aVoters'][] = trim( ($aVote['cName'] ?? '').' '.($aVote['cPosition'] ?? '') );
            }
        }

        return [ 'items' => array_values($aResult), 'nVoterCnt' => COUNT($aMember) ];
    }

    /**
     * 배열에서 문자열 값 꺼내기
     */
    private static function str( Array $aRaw, String $cKey ) : String
    {
        return isset($aRaw[$cKey]) && is_string($aRaw[$cKey]) ? trim($aRaw[$cKey]) : '';
    }
}
