// Two requests at the very same moment, without luck: the rows they are about to write are held by a third connection
// until both are waiting for them, then let go. Works on the browser test database only, and writes nothing itself.
import { spawn } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { DATABASE, ROOT } from './env.js';

/** together('select * from rent_plans where project_id = 5', [() => sendA(), () => sendB()]) → the answers of both. */
export async function together(select, requests) {
    if (!/^\s*select/i.test(select)) throw new Error('only select');
    const env = { ...process.env };
    for (const [, name, value] of readFileSync(`${ROOT}/phpunit.local.xml`, 'utf8').matchAll(/<env name="(DB_[A-Z]+)" value="([^"]*)"/g)) env[name] = value;
    const code = `$p=new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT")?:3306).";dbname=".$argv[1],getenv("DB_USERNAME"),getenv("DB_PASSWORD"));
        $p->beginTransaction(); $p->query($argv[2]." for update")->fetchAll(); echo "held\\n";
        $waiting = fn () => (int) $p->query("select count(*) from information_schema.processlist where db = database() and id <> connection_id() and command in ('Query', 'Execute')")->fetchColumn();
        $until = microtime(true) + 8; for ($seen = 0; $seen < 5 && microtime(true) < $until; usleep(20000)) $seen = $waiting() >= (int) $argv[3] ? $seen + 1 : 0;
        echo $seen >= 5 ? "both\\n" : "not both\\n"; $p->rollBack();`;
    const child = spawn('php', ['-r', code, '--', DATABASE, select, String(requests.length)], { env });
    let said = '', wrong = '';
    child.stderr.on('data', (d) => { wrong += d; });
    const held = new Promise((yes, no) => { child.stdout.on('data', (d) => { said += d; if (said.includes('held')) yes(); }); child.on('exit', () => no(new Error(`could not hold the rows: ${wrong}${said}`))); });
    const over = new Promise((r) => child.on('close', r));
    await held;
    // one after the other, so that each is taken by a free worker of the small PHP server; the rows are held meanwhile
    const answers = await Promise.all(requests.map((f, i) => new Promise((r) => setTimeout(r, i * 200)).then(f)));
    await over;
    if (!/^both$/m.test(said)) throw new Error('the two requests never waited together: the test proves nothing');
    return answers;
}
