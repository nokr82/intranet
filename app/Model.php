<?php
namespace App;

use DB\MySQLiClass As SQLS;

/**
 * 모든 모델의 부모 (꿀파일 동일)
 * 사용 : $this->connection('master')->insert(...) / $this->connection('slave')->getAll(...)
 */
Class Model extends SQLS
{
    public function __construct()
    {
    }

}
