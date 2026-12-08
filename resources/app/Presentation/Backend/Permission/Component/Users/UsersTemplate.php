<?php declare(strict_types=1);

namespace App\Presentation\Backend\Permission\Component\Users;

use App\Presentation\Backend\Permission\Component\BaseTemplate;


class UsersTemplate extends BaseTemplate
{
	/** The user may add roles to users (the button of the heading). */
	public bool $addAllowed = false;

	/** The form adds roles to chosen users (no user of the id). */
	public bool $adding = true;
}
