<?php declare(strict_types=1);

namespace App\Presentation\Backend\Permission\Component\Users;

use Drago\Utils\ExtraArrayHash;


class UsersValues extends ExtraArrayHash
{
	public const string UserIds = 'userIds',
		UserName = 'userName',
		Roles = 'roles';

	/** @var list<int> the users the roles are added to; only while adding */
	public array $userIds = [];

	/** @var list<string> role names; none leaves the user with the default role "user" */
	public array $roles = [];
}
