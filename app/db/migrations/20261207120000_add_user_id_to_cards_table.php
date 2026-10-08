<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Автор карточки. Созданные до этой миграции карточки останутся с NULL:
 * задним числом автора взять неоткуда. При удалении пользователя карточки
 * не удаляются — история доски дороже, автор просто обнуляется.
 */
class AddUserIdToCardsTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('cards')
            ->addColumn('user_id', 'integer', ['signed' => false, 'null' => true])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['user_id'])
            ->update();
    }
}
