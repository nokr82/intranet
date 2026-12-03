<?php
namespace App;

/**
 * URL 경로를 폴더 / 컨트롤러 클래스 / 메서드로 분리 (꿀파일 동일)
 *   /board/view → [ 'path' => 'board', 'class' => 'BoardController', 'func' => 'view' ]
 */
Class DivideController
{
    public $rData = [
                    'path'  => '',
                    'class' => '',
                    'func'  => ''
                ];

    public function __construct( $cPath='' )
    {
        if ($cPath != '') {
            $__tmpDir__ = explode( '/', $cPath );

            if (COUNT($__tmpDir__) > 1) {
                $this->rData = [
                        'path'  => $__tmpDir__[1],
                        'class' => ucfirst( $__tmpDir__[1] ).'Controller',
                        'func'  => isset( $__tmpDir__[2] ) && !empty( $__tmpDir__[2] ) ? $__tmpDir__[2] : 'index',
                    ];
            }
        }

        $this->returnData();
    }

    public function returnData( )
    {
        return $this->rData;
    }

}
