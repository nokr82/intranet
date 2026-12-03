<?php
namespace App;

use DB\MySQLiClass As SQLS;

/**
 * 모든 모델의 부모 (꿀파일 동일)
 * 사용 : $this->connection()->insert(...) / $this->connection()->getAll(...)
 */
Class Model extends SQLS
{
    public function __construct()
    {
    }

}
