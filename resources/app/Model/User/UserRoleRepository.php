<?php declare(strict_types=1);

namespace App\Model\User;

use Dibi\Connection;
use Dibi\Exception;
use Throwable;


/**
 * The roles of the users (table user_roles), by name; a user without a role has the default role "user". The sign-in
 * packages read them for the identity, the permission administration sets them.
 */
readonly class UserRoleRepository
{
	public function __construct(
		private Connection $connection,
	) {
	}


	/**
	 * Names of the roles given to the user.
	 * @return list<string>
	 * @throws Exception
	 */
	public function getRoles(int $userId): array
	{
		$roles = $this->connection->select(UserRoleEntity::ColumnRole)
			->from(UserRoleEntity::Table)
			->where('%n = ?', UserRoleEntity::ColumnUserId, $userId)
			->fetchPairs(value: UserRoleEntity::ColumnRole);

		return array_values(array_map(strval(...), $roles));
	}


	/**
	 * Gives the user the role; a role the user already has is kept.
	 * @throws Exception
	 */
	public function addRole(int $userId, string $role): void
	{
		$this->connection->insert(UserRoleEntity::Table, [
			UserRoleEntity::ColumnUserId => $userId,
			UserRoleEntity::ColumnRole => $role,
		])
			->setFlag('IGNORE')
			->execute();
	}


	/**
	 * Gives all the users all the roles, in one transaction; the roles they have are kept.
	 * @param list<int> $userIds
	 * @param list<string> $roles
	 * @throws Exception
	 * @throws Throwable
	 */
	public function addRoles(array $userIds, array $roles): void
	{
		$this->connection->transaction(function () use ($userIds, $roles): void {
			foreach ($userIds as $userId) {
				foreach ($roles as $role) {
					$this->addRole($userId, $role);
				}
			}
		});
	}


	/**
	 * Replaces the roles of the user, in one transaction; no role leaves the user with the default role "user".
	 * @param list<string> $roles
	 * @throws Exception
	 * @throws Throwable
	 */
	public function setRoles(int $userId, array $roles): void
	{
		$this->connection->transaction(function () use ($userId, $roles): void {
			$this->connection->delete(UserRoleEntity::Table)
				->where('%n = ?', UserRoleEntity::ColumnUserId, $userId)
				->execute();

			foreach ($roles as $role) {
				$this->addRole($userId, $role);
			}
		});
	}
}
