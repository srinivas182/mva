<?php

// Sprint 26C: a tiny stand-in for clamd, for MalwareScannerTest. Answers PING and one INSTREAM per
// connection: "FOUND" when the stream holds the EICAR test string, otherwise "OK". Not used in production.
$server = stream_socket_server('tcp://127.0.0.1:'.$argv[1], $errno, $err);
if (! $server) {
    exit(1);
}
fwrite(STDOUT, "ready\n");
$served = 0;
while ($served < (int) ($argv[2] ?? 5) && ($c = @stream_socket_accept($server, 20))) {
    $served++;
    $cmd = '';
    while (! str_ends_with($cmd, "\0") && ($b = fread($c, 1)) !== false && $b !== '') {
        $cmd .= $b;
    }
    if ($cmd === "zPING\0") {
        fwrite($c, "PONG\0");
        fclose($c);

        continue;
    }
    $data = '';
    while (true) {
        $len = unpack('N', (string) fread($c, 4))[1] ?? 0;
        if ($len === 0) {
            break;
        }
        $got = '';
        while (strlen($got) < $len) {
            $got .= fread($c, $len - strlen($got));
        }
        $data .= $got;
    }
    fwrite($c, str_contains($data, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE') ? "stream: Eicar-Signature FOUND\0" : "stream: OK\0");
    fclose($c);
}
