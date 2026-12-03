<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $db = $app['config']->get('database.connections.'.$connection);
        if ($connection !== 'mariadb' || ($db['database'] ?? '') !== 'silverrun_test' || ! empty($db['url'])) {
            throw new \RuntimeException('Tes PHP harus memakai MariaDB silverrun_test yang terisolasi.');
        }

        return $app;
    }
}
