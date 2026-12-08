# Drago Project Permission

Administration of roles and permissions for Drago Project: custom roles, their privileges on the pages and
buttons of the administration, and the roles of users, on top of the ACL of the packages.

[![PHP version](https://badge.fury.io/ph/drago-ex%2Fproject-permission.svg)](https://badge.fury.io/ph/drago-ex%2Fproject-permission)
[![Coding Style](https://github.com/drago-ex/project-permission/actions/workflows/coding-style.yml/badge.svg)](https://github.com/drago-ex/project-permission/actions/workflows/coding-style.yml)

## Requirements

- PHP >= 8.3, < 9
- MySQL or MariaDB
- [Drago Project](https://github.com/drago-ex/project)

## Installation

```bash
composer require drago-ex/project-permission
```

[Project Tools](https://github.com/drago-ex/project-tools) copies the files of the package into the project,
where you adapt them. Add its scripts and styles as [Assets](#assets) shows and build the assets again
(`npm run vite:build`).

## Database

The migrations create the tables `users` (the id, the name and the email of a user, the email
empty when the sign-in does not know it), `roles` (custom roles with a title, a
description and a state), `role_privileges` (role, resource, privilege) and `user_roles` (the roles of users, by
name). The package does not sign anybody in: the sign-in of the project adds its own columns to `users` (see
[Sign-in](#sign-in)), so its migrations run after these:

```bash
php vendor/bin/migration db:migrate --packages
```

The tables start empty; without custom roles and privileges only the ACL files apply, and a user without a role is
`user`. `bin/project-setup` of Drago Project runs the migrations for you.

## Assets

Register the Naja extension that saves a privilege right after its switch is changed in `assets/admin.js`:

```js
import PermissionToggle from './naja/permission-toggle.js';

registerNajaExtensions(
	// ...
	PermissionToggle
);
```

and its styles in `assets/admin.scss`:

```scss
@import 'naja/permission-toggle';
```

The lists of users and roles come from [drago-ex/datagrid](https://github.com/drago-ex/datagrid), set up in
`admin.js` and `admin.scss`.

## Roles of Users

A sign-in package creates the users and reads their roles for the identity from
`App\Model\User\UserRoleRepository`, and the permission administration sets them. A role can also be given in code:

```php
$userRoleRepository->addRole($userId, Drago\Permission\Role::Admin);
$userRoleRepository->getRoles($userId); // list of role names
```

## How It Works

The base is the ACL of [drago-ex/permission](https://github.com/drago-ex/permission): the roles guest, user and
admin and the `acl.neon` files of the packages. The administration adds:

- **custom roles** (e.g. `moderator`), which inherit `user`,
- **privileges** of a role on a presenter, also for the base roles `user` and `guest`,
- **roles of users**; a user may have more roles, a user without one is `user`.

The privileges offered are read from the code of the presenters: their pages (by the names of their actions and
templates, `default`) and signals and forms (`add`, `edit`, `delete`, `approveComment`, …), so a new page or button of any package shows up by itself. What the ACL files or
a parent role already allow is shown as inherited and locked; the administrator is allowed everything.

The list of roles shows each role with its title, its system name, a description and
its state; the privileges of a role that is not active do not apply. Every role in the list has a shield button, which opens its permissions in a side panel; the base roles
are in the menu "Base roles" above the list. The panel lists the presenters on the left, with the number of
allowed privileges, and the privileges of the selected one on the right. Each privilege has its description and labels of the places of the code that need it
(Page, Action, Form), in one row with its switch.

## Descriptions of Privileges

A package describes its privileges in the `acl.neon` next to its presenter and translates the texts in its own
translations:

```neon
parameters:
	permissionLabels:
		Backend:Blog:
			edit: 'Managing articles and categories (adding and editing)'
			delete: Deleting articles and categories
```

A page without a description shows the title of its template (`{block title}{='Articles'|translate}{/block}`). Quote a
description with parentheses, NEON would read it as an entity. Without this package the parameter is not used.

```latte
{link :Backend:Permission:}       {* the menu item: roles of users, or roles without that privilege *}
{link :Backend:Permission:users}  {* roles of users *}
{link :Backend:Permission:roles}  {* custom roles and their permissions *}
```

The menu item comes from `Backend/Permission/PermissionMenu.php` (a `MenuProvider`) of
[Drago UI](https://github.com/drago-ex/drago-ui).

## Sign-in

The package signs nobody in and does not depend on any way of signing in. So that a project without a sign-in can
be tried, the administration is open to the guest: `Backend:Admin` of
[Project Backend](https://github.com/drago-ex/project-backend), `Backend:Menu` of
[Drago UI](https://github.com/drago-ex/drago-ui) and `Backend:Permission` of this package allow `guest` in their
`acl.neon`. Whoever opens such a project can change the roles and permissions of everybody, so do not put it on the
internet without a sign-in.

To require a sign-in and let the real roles and permissions decide:

1. Remove the rule for guests from the `acl.neon` files of the administration,
   `app/Presentation/Backend/Admin/acl.neon`, `app/Presentation/Backend/Menu/acl.neon` and
   `app/Presentation/Backend/Permission/acl.neon`; the resource and the descriptions of the privileges stay:

   ```neon
   security:
   	resources:
   		Backend:Permission:

   	# remove for a project with a sign-in
   	rules:
   		allow:
   			- [guest, Backend:Permission]
   ```

2. Give the guest a sign-in page: the ACL check of [Drago Permission](https://github.com/drago-ex/permission)
   sends a guest who opens a closed page to `:Sign:in` with a backlink (`signInDestination()` of its trait
   `Authorization` changes the target), so the presenter of the sign-in allows `guest` in its own `acl.neon`.
3. Put the roles of the user into the identity when signing in: `UserRoleRepository::getRoles()`, or `user` when
   the user has none (see [Roles of Users](#roles-of-users)).
4. Keep the users in the table `users`: the sign-in adds the columns it needs (`ALTER TABLE users ADD …`) by
   a migration that runs after the migrations of this package (`migration-priority` higher than 5).

A sign-in package can do the first step on its installation, by replacing these files with ones without the rule.
Then a guest goes to the sign-in, the administrator is allowed everything, another role only what the permissions
page gives it, and a signed-in user without such a privilege gets the error 403.

## Permissions

- The pages are checked by the privileges `users` and `roles` of `Backend:Permission`, opening the permissions
  of a role by `permissions`, changing them by `setPermissions`, the state of a role by `activate`, adding roles and giving them to users by
  `add`, editing roles and the roles of users by `edit`, deleting by `delete`, exporting to CSV by `export`.
- Whoever may edit the roles of users can give any role, including `admin`; give `edit` only to administrators.
- The base roles come from the ACL files and cannot be changed here. The name of a custom role is its key, so
  it cannot be changed; its title and description can.

## Role Switch in Tracy

In debug mode the Tracy bar has the role switch panel of [drago-ex/permission](https://github.com/drago-ex/permission)
(registered in `Backend/Permission/conf.neon`): choose a role, custom roles included, to try the application as
that role without another account; **My roles** brings the real ones back.
