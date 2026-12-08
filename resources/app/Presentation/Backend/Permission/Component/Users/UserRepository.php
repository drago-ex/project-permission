<?php declare(strict_types=1);

namespace App\Presentation\Backend\Permission\Component\Users;

use App\Model\User\UserRoleEntity;
use Dibi\Connection;
use Dibi\Exception;
use Dibi\Fluent;
use Drago\Database\Table;
use Drago\Permission\Role;


/** The users as the permission administration lists them. */
readonly class UserRepository
{
	/** @var Table<UsersEntity> */
	public Table $table;


	public function __construct(Connection $db)
	{
		$this->table = new Table($db, UsersEntity::Table, UsersEntity::PrimaryKey, UsersEntity::class);
	}


	/**
	 * The names of all users by id, in the order of the names.
	 * @return array<int, string>
	 * @throws Exception
	 */
	public function getNames(): array
	{
		return array_map(strval(...), $this->table->getConnection()
			->select('%n, %n', UsersEntity::PrimaryKey, UsersEntity::ColumnUsername)
			->from(UsersEntity::Table)
			->orderBy(UsersEntity::ColumnUsername)
			->fetchPairs(UsersEntity::PrimaryKey, UsersEntity::ColumnUsername));
	}


	/**
	 * All users with their role names ("user" for a user without a role, who has the default role). A derived table,
	 * so the grid filters and sorts "roles" like a column (WHERE cannot use the alias of GROUP_CONCAT).
	 */
	public function getAllUserRoles(): Fluent
	{
		$connection = $this->table->getConnection();
		$users = $connection->select(
			'u.id, u.username, COALESCE(GROUP_CONCAT(ur.role ORDER BY ur.role SEPARATOR ", "), %s) AS roles',
			Role::User,
		)
			->from(UsersEntity::Table)
			->as('u')
			->leftJoin(UserRoleEntity::Table)
			->as('ur')
			->on('ur.%n = u.id', UserRoleEntity::ColumnUserId)
			->groupBy('u.id, u.username');

		return $connection->select('*')
			->from('(%SQL) AS t', (string) $users)
			->orderBy('id DESC');
	}
}
