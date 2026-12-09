<?php
// 프로필 사진 경로·주소·삭제 테스트 : php tests/directory/profile_photo_test.php
require __DIR__.'/../bootstrap.php';

use App\directory\ProfilePhoto;

// 테스트용 파일 준비 (끝에서 삭제로 정리됨)
if (!is_dir(ProfilePhoto::DIR)) {
    mkdir(ProfilePhoto::DIR, 0755, true);
}
file_put_contents(ProfilePhoto::DIR.'test_photo.png', 'x');

t_eq( ProfilePhoto::path(''), '', '빈 파일명' );
t_eq( ProfilePhoto::path('../config/db.php'), '', '경로 이탈 차단' );
t_eq( ProfilePhoto::path('nope.png'), '', '없는 파일' );
t_true( ProfilePhoto::path('test_photo.png') !== '', '있는 파일' );
t_eq( ProfilePhoto::url(['nIdx' => 3, 'cPhoto' => '']), '', '사진 없음 → 빈 주소' );
t_eq( ProfilePhoto::url(['nIdx' => 3, 'cPhoto' => 'profile_a.png']), '/directory/photo?nIdx=3&v=profile_a.png', '사진 주소' );
ProfilePhoto::delete('test_photo.png');
t_eq( ProfilePhoto::path('test_photo.png'), '', '삭제됨' );
