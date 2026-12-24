// Read-only look at the browser test database, for checks a screen cannot answer.  node tests/browser/kit/sql.js "select ..."
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { DATABASE, ROOT } from './env.js';

export function rows(sql) {
    if (!/^\s*select/i.test(sql)) throw new Error('only select');
    const env = { ...process.env };
    for (const [, name, value] of readFileSync(`${ROOT}/phpunit.local.xml`, 'utf8').matchAll(/<env name="(DB_[A-Z]+)" value="([^"]*)"/g)) env[name] = value;
    const code = '$p=new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306).";dbname=".$argv[1],getenv("DB_USERNAME"),getenv("DB_PASSWORD"));echo json_encode($p->query($argv[2])->fetchAll(PDO::FETCH_ASSOC));';
    return JSON.parse(execFileSync('php', ['-r', code, '--', DATABASE, sql], { env, encoding: 'utf8' }));
}
if (process.argv[1] === import.meta.filename) console.log(JSON.stringify(rows(process.argv[2]), null, 1));
