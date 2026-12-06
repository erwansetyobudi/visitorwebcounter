<?php
use SLiMS\Migration\Migration;
use SLiMS\DB;

class addGeoAndDeviceColumns extends Migration
{
    public function up()
    {
        $db = DB::getInstance();

        $columns = [
            'ip_address'   => "VARCHAR(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `uniqueuserid`",
            'country_code' => "CHAR(5) COLLATE utf8mb4_unicode_ci DEFAULT 'UN' AFTER `ip_address`",
            'country_name' => "VARCHAR(100) COLLATE utf8mb4_unicode_ci DEFAULT 'Tidak Diketahui' AFTER `country_code`",
            'browser'      => "VARCHAR(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `country_name`",
            'os'           => "VARCHAR(80) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `browser`",
            'device_type'  => "VARCHAR(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `os`"
        ];

        foreach ($columns as $col => $definition) {
            $exists = $db->query("SHOW COLUMNS FROM `vistor_log` LIKE '$col'")->fetch();
            if (!$exists) {
                $db->query("ALTER TABLE `vistor_log` ADD COLUMN `$col` $definition");
            }
        }

        // Tambah index untuk mempercepat query statistik
        $idxCountry = $db->query("SHOW INDEX FROM `vistor_log` WHERE Key_name = 'idx_country_code'")->fetch();
        if (!$idxCountry) {
            $db->query("ALTER TABLE `vistor_log` ADD INDEX `idx_country_code` (`country_code`), ADD INDEX `idx_inputdate` (`inputdate`)");
        }
    }

    public function down()
    {
        // Biarkan kosong agar data historis tetap aman saat plugin dinonaktifkan sementara
    }
}