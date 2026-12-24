<?php

namespace App\Support\Database;

use Illuminate\Database\SQLiteConnection;

class ReadOnceSqliteConnection extends SQLiteConnection
{
    use ReadsOnce;
}
