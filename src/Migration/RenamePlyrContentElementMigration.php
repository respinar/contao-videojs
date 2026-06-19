<?php

declare(strict_types=1);

namespace Respinar\ContaoVideojsBundle\Migration;

use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;

/**
 * Renames existing "plyr" content elements (from respinar/contao-plyr) to "videojs".
 */
class RenamePlyrContentElementMigration extends AbstractMigration
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function shouldRun(): bool
    {
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist(['tl_content'])) {
            return false;
        }

        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_content WHERE type = 'plyr'") > 0;
    }

    public function run(): MigrationResult
    {
        $count = $this->connection->executeStatement("UPDATE tl_content SET type = 'videojs' WHERE type = 'plyr'");

        return $this->createResult(true, 'Renamed '.$count.' "plyr" content element(s) to "videojs".');
    }
}
