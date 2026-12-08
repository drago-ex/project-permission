<?php declare(strict_types=1);

namespace App\Presentation\Backend\Permission\Component\Users;

use Drago\Database\Entity;


/** The users as the permission administration needs them: the base of the table, without the columns of the sign-in. */
class UsersEntity extends Entity
{
	public const string Table = 'users',
		PrimaryKey = 'id',
		ColumnUsername = 'username';

	public int $id;
	public string $username;
}
