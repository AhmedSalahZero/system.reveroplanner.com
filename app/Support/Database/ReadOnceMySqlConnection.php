<?php

namespace App\Support\Database;

use Illuminate\Database\MySqlConnection;

class ReadOnceMySqlConnection extends MySqlConnection
{
    use ReadsOnce;
}
