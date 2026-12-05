<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;

return [
    'up' => static function (): void {
        if (Capsule::schema()->hasTable('partitioned_logs')) {
            return;
        }

        // MySQL パーティショニングの制約: 主キー・一意キーにはパーティションキー (log_month) を含める必要がある
        Capsule::statement(<<<'SQL'
            CREATE TABLE partitioned_logs (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                log_month INT UNSIGNED NOT NULL COMMENT 'YYYYMM',
                message VARCHAR(100) NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (id, log_month)
            ) ENGINE=InnoDB
            PARTITION BY RANGE (log_month) (
                PARTITION p202610 VALUES LESS THAN (202611),
                PARTITION p202611 VALUES LESS THAN (202612),
                PARTITION p202612 VALUES LESS THAN (202701),
                PARTITION pmax    VALUES LESS THAN MAXVALUE
            )
        SQL);
    },
];
