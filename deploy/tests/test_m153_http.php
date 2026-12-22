<?php
/** Private loopback-only synthetic HTTP acceptance. No real ERP configuration. */
$root = dirname(__DIR__, 2);
$port = 18444;
function m144Require($condition) { if (!$condition) throw new RuntimeException('Synthetic HTTP acceptance failed at '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']); }
function m144Get($query) {
    global $port;
    $socket = stream_socket_client('tcp://127.0.0.1:'.$port, $error, $message, 5);
    m144Require(is_resource($socket));
    stream_set_timeout($socket, 5);
    $path = '/custom/chinaplanetcustomercenter/balance.php?'.$query;
    fwrite($socket, "GET ".$path." HTTP/1.0\r\nHost: 127.0.0.1\r\nConnection: close\r\n\r\n");
    $response = stream_get_contents($socket); fclose($socket);
    m144Require(is_string($response) && strpos($response, "\r\n\r\n") !== false);
    [$headers,$body] = explode("\r\n\r\n", $response, 2);
    m144Require(stripos($headers, 'X-M144-Fixture: synthetic-only') !== false);
    preg_match('~HTTP/\S+ (\d+)~', $headers, $match);
    m144Require(strpos($body,'Fatal error') === false && strpos($body,'Warning:') === false);
    return [(int)$match[1],$body];
}
    $started = false;
    for ($attempt=0; $attempt<40; $attempt++) {
        $socket = @stream_socket_client('tcp://127.0.0.1:'.$port, $error, $message, .1);
        if ($socket) { fclose($socket); $started = true; break; }
        usleep(50000);
    }
    m144Require($started);
    [$status,$body] = m144Get('projectid=10');
    m144Require($status === 200 && strpos($body,'DEMO-10') !== false && strpos($body,'100.00') !== false
        && strpos($body,'CNY') === false && strpos($body,'Published other-project cost') === false
        && strpos($body,'currency=USD') !== false && strpos($body,'projectid=10') !== false
        && strpos($body,'has not been published') !== false && strpos($body,'PRIVATE HIDDEN') === false);
    [$status,$body] = m144Get('projectid=14');
    m144Require($status === 200 && strpos($body,'No published balance') !== false && strpos($body,'0.00') === false && strpos($body,'CNY') === false);
    [$status,$body] = m144Get('');
    m144Require($status === 200 && strpos($body,'75.00') !== false && strpos($body,'Published other-project cost') !== false);
    foreach (['projectid=11','projectid=12','projectid=99','projectid=-1','projectid[]=10'] as $query) {
        [$status,$body] = m144Get($query);
        m144Require($status === 403 && strpos($body,'PRIVATE') === false && strpos($body,'Published project receipt') === false);
    }
    [$status,$body] = m144Get('projectid=10&published=1');
    m144Require($status === 200 && strpos($body,'400.00') !== false && strpos($body,'DEMO-10') !== false && strpos($body,'PRIVATE source') === false && strpos($body,'500.00') !== false && strpos($body,'PRIVATE HIDDEN') === false && strpos($body,'Published other-project cost') === false);
    [$status,$body] = m144Get('empty=1');
    m144Require($status === 200 && strpos($body,'0.00') === false && strpos($body,'No published balance') !== false);
    echo "M153_HTTP_NATIVE_PASS 10\n";
