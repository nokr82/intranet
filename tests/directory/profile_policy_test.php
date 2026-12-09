<?php
// 직원 디렉터리 입력 검증·검색어·이니셜·부서 표시 테스트 : php tests/directory/profile_policy_test.php
require __DIR__.'/../bootstrap.php';

use App\directory\ProfilePolicy As P;

// ---- 프로필 입력 검증 ----
t_eq( P::checkProfile('010-1234-5678', '급여', '안녕하세요'), '', '정상 입력 통과' );
t_eq( P::checkProfile('', '', ''), '', '모두 빈 값 통과' );
t_eq( P::checkProfile('010-abc', '', ''), '연락처는 숫자와 - 만 입력해 주세요.', '연락처 문자 거절' );
t_eq( P::checkProfile(str_repeat('1', 21), '', ''), '연락처는 숫자와 - 만 입력해 주세요.', '연락처 21자 거절' );
t_eq( P::checkProfile('', str_repeat('가', 200), ''), '', '담당 업무 200자 통과' );
t_eq( P::checkProfile('', str_repeat('가', 201), ''), '담당 업무는 200자 이하로 입력해 주세요.', '담당 업무 201자 거절' );
t_eq( P::checkProfile('', '', str_repeat('가', 201)), '한 줄 소개는 200자 이하로 입력해 주세요.', '소개 201자 거절' );

// ---- 검색어 정리 ----
t_eq( P::cleanKeyword(['x']), '', '배열 검색어 무시' );
t_eq( P::cleanKeyword('  <b>홍길동</b> '), '홍길동', '태그·공백 제거' );
t_eq( P::cleanKeyword("50%_'a"), "50%_'a", '특수문자는 그대로 (이스케이프는 모델 몫)' );
t_eq( mb_strlen( P::cleanKeyword(str_repeat('가', 60)) ), 50, '50자로 자름' );

// ---- 이니셜 ----
t_eq( P::initial('홍길동'), '홍', '한글 이니셜' );
t_eq( P::initial('  kim'), 'k', '앞 공백 무시' );
t_eq( P::initial('   '), '?', '빈 이름' );

// ---- 부서 표시 ----
t_eq( P::deptLabel(['cDeptName' => '영업부', 'emDeptUse' => 'Y']), '영업부', '사용 중 부서' );
t_eq( P::deptLabel(['cDeptName' => '영업부', 'emDeptUse' => 'N']), '부서 미지정', '사용 중지 부서' );
t_eq( P::deptLabel(['cDeptName' => null, 'emDeptUse' => null]), '부서 미지정', '부서 없음' );
