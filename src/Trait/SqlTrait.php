<?php

namespace App\Trait;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;

trait SqlTrait
{
    public function jsonArrayAgg(AbstractPlatform $platform) {

        return $platform instanceof SQLitePlatform
            ? 'JSON_GROUP_ARRAY'
            : 'JSON_ARRAYAGG';
    }
}
