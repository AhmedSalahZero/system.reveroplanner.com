<?php

namespace App\Support\Database;

use Illuminate\Database\MariaDbConnection;

class ReadOnceMariaDbConnection extends MariaDbConnection
{
    use ReadsOnce;
}
