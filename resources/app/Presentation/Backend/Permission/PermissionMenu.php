<?php declare(strict_types=1);

namespace App\Presentation\Backend\Permission;

use Drago\UI\Backend\Menu\MenuItem;
use Drago\UI\Backend\Menu\MenuProvider;


/**
 * The item of the permissions in the administration menu of drago-ex/drago-ui; the page only redirects to
 * the users or the roles, so it is shown with either privilege.
 */
final class PermissionMenu implements MenuProvider
{
	public function getItems(): array
	{
		return [new MenuItem(
			'permission',
			'Permissions',
			'Backend:Permission:default',
			'bi-shield-lock',
			section: 'system',
			order: 30,
			allow: ['Backend:Permission', 'users', 'roles'],
		)];
	}
}
