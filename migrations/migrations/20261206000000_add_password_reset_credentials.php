<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddPasswordResetCredentials extends AbstractMigration
{
    public function change(): void
    {
        $this->table('users')
            ->addColumn('password_reset_token_hash', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('password_reset_expires_at', 'integer', ['null' => true, 'default' => null])
            ->addIndex(['password_reset_token_hash'], ['unique' => true])
            ->update();
    }
}
