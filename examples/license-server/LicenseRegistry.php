<?php
declare(strict_types=1);

final class LicenseRegistry
{
    public static function register(PDO $pdo,string $token,string $userId,string $start,string $end): void
    {
        $stmt=$pdo->prepare('INSERT INTO licenses (fingerprint,user_id,starts_on,expires_on) VALUES (?,?,?,?)');
        $stmt->execute([hash('sha256',$token),$userId,$start,$end]);
    }
    public static function decision(?array $row,?DateTimeImmutable $now=null): array
    {
        $status='UNREGISTERED'; $expiresAt=null; $expiresOn=null;
        if ($row!==null) {
            $zone=new DateTimeZone('Asia/Jakarta');
            $today=($now??new DateTimeImmutable('now',$zone))->setTimezone($zone)->format('Y-m-d');
            $status=$row['revoked_at']!==null?'REVOKED':($today<$row['starts_on']?'NOT_YET_VALID':($today>$row['expires_on']?'EXPIRED':'VALID'));
            if ($status==='VALID') {
                $expiresOn=$row['expires_on'];
                $expiresAt=(new DateTimeImmutable($expiresOn.' 00:00:00',$zone))->modify('+1 day')->getTimestamp();
            }
        }
        return ['valid'=>$status==='VALID','status'=>$status,'expiresAt'=>$expiresAt,'expiresOn'=>$expiresOn];
    }
    public static function check(PDO $pdo,string $token): array
    {
        $stmt=$pdo->prepare('SELECT starts_on, expires_on, revoked_at FROM licenses WHERE fingerprint=?');
        $stmt->execute([hash('sha256',$token)]);
        try { $row=$stmt->fetch(PDO::FETCH_ASSOC); } finally { $stmt->closeCursor(); }
        return self::decision($row===false?null:$row);
    }
}
