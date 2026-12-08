<?php
declare(strict_types=1);

/** Online-only license validator. No decryption or issuing keys on customer servers. */
final class LicenseHelper
{
    private const MAX_TOKEN = 1024;
    private static function result(string $status, ?int $expiresAt=null, ?string $expiresOn=null): array
    {
        return ['valid'=>$status === 'VALID','status'=>$status,'expiresAt'=>$expiresAt,'expiresOn'=>$expiresOn];
    }
    public static function token(string $contents): ?string
    {
        $token = rtrim($contents, "\r\n");
        if ($token === '' || strlen($token)>self::MAX_TOKEN) return null;
        $raw = base64_decode($token, true);
        return $raw !== false && base64_encode($raw)===$token && str_starts_with($raw,'PHL3') && strlen($raw)>32 ? $token : null;
    }
    /** Call only after successful credential authentication; no automatic retry. */
    public static function validateAtLogin(string $path, string $serverUrl): array
    {
        if ($path === '' || str_contains($path,'://') || str_contains($path,"\0") || is_link($path)) return self::result('CONFIG_ERROR');
        if (!is_file($path)) return self::result('MISSING');
        $raw = @file_get_contents($path,false,null,0,self::MAX_TOKEN+3);
        $token = is_string($raw) && strlen($raw)<=self::MAX_TOKEN+2 ? self::token($raw) : null;
        if ($token === null) return self::result('INVALID');
        $url = parse_url($serverUrl);
        if (!is_array($url) || ($url['scheme']??'')!=='https' || empty($url['host'])
            || isset($url['user']) || isset($url['pass']) || isset($url['fragment']) || isset($url['query'])
            || !filter_var($serverUrl,FILTER_VALIDATE_URL) || preg_match('/[\x00-\x20\x7F]/',$serverUrl)) return self::result('CONFIG_ERROR');
        if (!extension_loaded('openssl') || !filter_var(ini_get('allow_url_fopen'),FILTER_VALIDATE_BOOLEAN)) return self::result('CONFIG_ERROR');
        $context = stream_context_create([
            'http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nAccept: application/json\r\nConnection: close\r\nCache-Control: no-store\r\n",
                'content'=>json_encode(['token'=>$token],JSON_THROW_ON_ERROR),'timeout'=>5.0,'follow_location'=>0,'max_redirects'=>0,'ignore_errors'=>true,'protocol_version'=>1.1],
            'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false],
        ]);
        try {
            $stream = @fopen($serverUrl,'rb',false,$context);
            if ($stream===false) return self::result('SERVER_UNAVAILABLE');
            try {
                $body=stream_get_contents($stream,4097);
                $meta=stream_get_meta_data($stream);
            } finally { fclose($stream); }
            if (($meta['timed_out']??true) || !is_string($body) || strlen($body)>4096
                || !preg_match('~^HTTP/\S+ 200(?: |$)~',$meta['wrapper_data'][0]??'')) return self::result('SERVER_UNAVAILABLE');
            return self::acceptResponse($body);
        } catch (Throwable) { return self::result('SERVER_UNAVAILABLE'); }
    }
    /** Internal response parser; only call with authenticated HTTPS server response. */
    public static function acceptResponse(string $body): array
    {
        try {
            $r=json_decode($body,true,4,JSON_THROW_ON_ERROR);
            if (!is_array($r) || !is_bool($r['valid']??null) || !is_string($r['status']??null)) return self::result('SERVER_UNAVAILABLE');
            if ($r['valid']===false && in_array($r['status'],['UNREGISTERED','REVOKED','NOT_YET_VALID','EXPIRED','INVALID'],true)) return self::result($r['status']);
            if ($r['valid']!==true || $r['status']!=='VALID') return self::result('SERVER_UNAVAILABLE');
            $checked=self::sessionStatus($r);
            return $checked['status']==='INVALID_SESSION' ? self::result('SERVER_UNAVAILABLE') : $checked;
        } catch (Throwable) { return self::result('SERVER_UNAVAILABLE'); }
    }
    /** No network and no file reads. Cached authorization belongs in server-side session. */
    public static function sessionStatus(mixed $cached, ?int $now=null): array
    {
        if (!is_array($cached) || !is_bool($cached['valid']??null) || !is_string($cached['status']??null)) return self::result('INVALID_SESSION');
        if ($cached['valid']===false && in_array($cached['status'],['MISSING','INVALID','CONFIG_ERROR','SERVER_UNAVAILABLE','UNREGISTERED','REVOKED','NOT_YET_VALID','EXPIRED','INVALID_SESSION'],true)) return self::result($cached['status']);
        if ($cached['valid']!==true || $cached['status']!=='VALID' || !is_int($cached['expiresAt']??null) || !is_string($cached['expiresOn']??null)) return self::result('INVALID_SESSION');
        try {
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$cached['expiresOn'],new DateTimeZone('Asia/Jakarta'));
            if ($date===false || $date->format('Y-m-d')!==$cached['expiresOn'] || $date->modify('+1 day')->getTimestamp()!==$cached['expiresAt']) return self::result('INVALID_SESSION');
        } catch (Throwable) { return self::result('INVALID_SESSION'); }
        return self::result(($now??time()) >= $cached['expiresAt'] ? 'EXPIRED':'VALID',$cached['expiresAt'],$cached['expiresOn']);
    }
}
