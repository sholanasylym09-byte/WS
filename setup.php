<?php

require __DIR__.'/vendor/autoload.php';
$file = __DIR__.'/database/database.sqlite';
if (file_exists($file)) {
    exit("Database already exists\n");
}
$sql = file_get_contents(__DIR__.'/database/db-dump.sql');
$db = new PDO('sqlite:'.$file);
$db->exec('PRAGMA foreign_keys=ON; BEGIN; PRAGMA defer_foreign_keys=ON');
try {
    preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?\x60(\w+)\x60 \((.*?)\) ENGINE/s', $sql, $tables, PREG_SET_ORDER);
    if (count($tables) !== 9) {
        throw new Exception('Unexpected dump');
    }
    foreach ($tables as [,$table,$columns]) {
        $columns = str_replace(['int(11) PRIMARY KEY NOT NULL AUTO_INCREMENT', "enum('talk','workshop')"], ['INTEGER PRIMARY KEY', "TEXT CHECK(type IN ('talk','workshop'))"], $columns);
        preg_match_all('/ALTER TABLE \x60'.$table.'\x60\s+ADD CONSTRAINT (.*?);/s', $sql, $keys);
        foreach ($keys[1] as $key) {
            $columns .= ', CONSTRAINT '.str_replace('ADD CONSTRAINT', 'CONSTRAINT', $key);
        }
        $db->exec("CREATE TABLE $table ($columns)");
    }
    preg_match_all('/^INSERT (?:IGNORE )?INTO .*?;(?=\r?$)/ms', $sql, $rows);
    foreach ($rows[0] as $row) {
        $db->exec(str_replace(['INSERT IGNORE', "\\'", '\\n', '\\r'], ['INSERT', "''", "\n", "\r"], $row));
    }
    foreach ([1, 2] as $id) {
        $db->prepare('UPDATE organizers SET email=?,password_hash=? WHERE id=?')->execute(["demo$id@worldskills.org", password_hash("demopass$id", PASSWORD_BCRYPT), $id]);
    }
    foreach (['event', 'session'] as $kind) {
        $extra = $kind === 'event' ? 'comment TEXT,' : '';
        $db->exec("CREATE TABLE {$kind}_ratings (
attendee_id INTEGER NOT NULL REFERENCES attendees(id),
{$kind}_id INTEGER NOT NULL REFERENCES {$kind}s(id),
rating INTEGER NOT NULL CHECK(typeof(rating)='integer' AND rating BETWEEN 1 AND 5),
$extra rated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY(attendee_id, {$kind}_id))");
    }
    $db->exec('COMMIT');
    echo 'Imported '.$db->query('SELECT count(*) FROM registrations')->fetchColumn()." registrations\n";
} catch (Throwable $e) {
    $db = null;
    unlink($file);
    throw $e;
}
