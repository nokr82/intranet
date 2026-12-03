<?php
namespace App\error;

use App\BaseController;

/**
 * 없는 페이지 (404)
 */
Class ErrorController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        http_response_code(404);
        echo $this->display( 'pc/error/404' );
    }

}
