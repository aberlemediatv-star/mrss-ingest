<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FtpDestination extends Model
{
    use BelongsToTenant;

    public const PARTNER_GENERIC = 'generic';

    public const PARTNER_WAIPU = 'waipu';

    public const PARTNER_RAKUTEN = 'rakuten';

    public const PARTNER_JOYN = 'joyn';

    /** @deprecated use DRIVER_FTPS_EXPLICIT */
    public const DRIVER_FTP_LEGACY = 'ftp';

    /** FTP ohne Verschlüsselung */
    public const DRIVER_FTP = 'ftp';

    /** FTPS: TLS explizit (AUTH TLS, typisch Port 21) */
    public const DRIVER_FTPS_EXPLICIT = 'ftps_explicit';

    /** FTPS: TLS implizit (typisch Port 990) */
    public const DRIVER_FTPS_IMPLICIT = 'ftps_implicit';

    /** SFTP (SSH) mit Passwort */
    public const DRIVER_SFTP = 'sftp';

    /** SFTP mit SSH-Privatkey (optional Passphrase) */
    public const DRIVER_SFTP_KEY = 'sftp_key';

    /** @return array<string, string> */
    public static function partnerLabels(): array
    {
        return [
            self::PARTNER_GENERIC => 'Allgemein',
            self::PARTNER_WAIPU => 'Waipu TV',
            self::PARTNER_RAKUTEN => 'Rakuten TV',
            self::PARTNER_JOYN => 'Joyn',
        ];
    }

    /**
     * Anlieferungs-Protokolle (FTP / FTPS / SFTP).
     *
     * @return array<string, string> driver => label
     */
    public static function driverLabels(): array
    {
        return [
            self::DRIVER_FTP => 'FTP (unverschlüsselt)',
            self::DRIVER_FTPS_EXPLICIT => 'FTPS – TLS explizit (AUTH TLS, typisch 21)',
            self::DRIVER_FTPS_IMPLICIT => 'FTPS – TLS implizit (typisch 990)',
            self::DRIVER_SFTP => 'SFTP – Passwort',
            self::DRIVER_SFTP_KEY => 'SFTP – SSH-Privatkey',
        ];
    }

    /** @return list<string> */
    public static function ftpFamilyDrivers(): array
    {
        return [
            self::DRIVER_FTP,
            self::DRIVER_FTPS_EXPLICIT,
            self::DRIVER_FTPS_IMPLICIT,
        ];
    }

    /** @return list<string> */
    public static function sftpFamilyDrivers(): array
    {
        return [
            self::DRIVER_SFTP,
            self::DRIVER_SFTP_KEY,
        ];
    }

    protected $fillable = [
        'customer_id',
        'name',
        'partner',
        'driver',
        'host',
        'port',
        'username',
        'password',
        'private_key',
        'passphrase',
        'use_ssh_agent',
        'host_fingerprint',
        'root_path',
        'passive',
        'use_ssl',
        'ftp_utf8',
        'ignore_passive_address',
        'timeout',
        'is_active',
        'notes',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'private_key' => 'encrypted',
            'passphrase' => 'encrypted',
            'passive' => 'boolean',
            'use_ssl' => 'boolean',
            'use_ssh_agent' => 'boolean',
            'ftp_utf8' => 'boolean',
            'ignore_passive_address' => 'boolean',
            'is_active' => 'boolean',
            'timeout' => 'integer',
            'port' => 'integer',
        ];
    }
}
