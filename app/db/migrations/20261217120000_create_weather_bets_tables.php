<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Валюта и ставки на прогноз погоды.
 *
 * users.balance — текущий баланс (стартует с 22 единиц при начислении);
 * wallet_daily_grants — фиксирует, за какие дни начисление уже сделано,
 * чтобы перезапуск или двойной тик не подарил валюту дважды;
 * weather_bets — ставка на конкретную дату: погода окажется такой (прогноз
 * сбудется) или нет. Результат ставит проверяющая задача.
 */
class CreateWeatherBetsTables extends AbstractMigration
{
    public function change(): void
    {
        $this->table('users')
            ->addColumn('balance', 'integer', ['signed' => false, 'default' => 0])
            ->update();

        $this->table('wallet_daily_grants')
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('grant_date', 'string', ['limit' => 10])
            ->addColumn('amount', 'integer', ['signed' => false, 'default' => 0])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['user_id', 'grant_date'], ['unique' => true])
            ->create();

        $this->table('weather_bets')
            ->addColumn('user_id', 'integer', ['signed' => false])
            ->addColumn('target_date', 'string', ['limit' => 10])
            ->addColumn('choice', 'string', ['limit' => 16])
            ->addColumn('stake', 'integer', ['signed' => false])
            ->addColumn('status', 'string', ['limit' => 16, 'default' => 'pending'])
            ->addColumn('payout', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('poll', 'integer', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('resolved_at', 'datetime', ['null' => true])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['user_id', 'status'])
            ->addIndex(['target_date', 'status'])
            ->create();
    }
}
