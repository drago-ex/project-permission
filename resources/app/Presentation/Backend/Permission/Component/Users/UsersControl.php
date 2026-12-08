<?php declare(strict_types=1);

namespace App\Presentation\Backend\Permission\Component\Users;

use App\Model\User\UserRoleRepository;
use App\Presentation\Backend\Permission\Component\BaseControl;
use App\Presentation\Backend\Permission\Component\Factory;
use App\Presentation\Backend\Permission\Component\Roles\RolesRepository;
use Dibi\Exception;
use Drago\Application\UI\Alert;
use Drago\Datagrid\DataGrid;
use Drago\Datagrid\Exception\InvalidColumnException;
use Drago\Datagrid\Exception\InvalidConfigurationException;
use Drago\Permission\Add;
use Drago\Permission\Edit;
use Drago\Permission\Role;
use Drago\Permission\View;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Attributes\Requires;
use Nette\Application\BadRequestException;
use Nette\Application\ForbiddenRequestException;
use Nette\Application\UI\Form;
use Nette\Application\UI\InvalidLinkException;
use Nette\Security\Permission;
use Nette\Utils\Html;
use Throwable;
use Tracy\Debugger;
use Tracy\ILogger;


/**
 * The roles of the users: every user is listed, one without a role has the default role "user". One form adds roles
 * to chosen users and edits the roles of the user of the persistent id (Nette best-practices/creating-editing-form);
 * the users themselves come from the sign-in package.
 */
class UsersControl extends BaseControl
{
	/** The user whose roles are edited; null while roles are added to chosen users. */
	#[Persistent]
	public ?int $id = null;


	public function __construct(
		public Factory $factory,
		private readonly UserRepository $userRepository,
		private readonly UserRoleRepository $userRoleRepository,
		private readonly RolesRepository $rolesRepository,
	) {
		parent::__construct($this->factory);
	}


	public function render(): void
	{
		$template = $this->createRender();
		assert($template instanceof UsersTemplate);
		$template->addAllowed = $this->isAllowed('add');
		$template->adding = $this->id === null;
		$template->setFile(__DIR__ . '/users.latte');
		$template->render();
	}


	/** Opens the empty form, which adds roles to chosen users. */
	#[Add]
	#[Requires(ajax: true)]
	public function handleAdd(): void
	{
		$this->id = null;
		$this->redrawOffCanvas();
	}


	/**
	 * Opens the form with the roles of the user; the id is set before the form is created.
	 * @throws Exception
	 * @throws BadRequestException
	 */
	#[Edit]
	#[Requires(ajax: true)]
	public function handleEdit(int $id): void
	{
		$this->getItemTitle($id) ?? $this->error();
		$this->id = $id;
		$this->getComponent('users')->setDefaults([
			UsersValues::Roles => $this->userRoleRepository->getRoles($id),
		]);
		$this->redrawOffCanvas();
	}


	/**
	 * @throws InvalidColumnException
	 * @throws InvalidConfigurationException
	 */
	protected function createComponentDataGrid(): DataGrid
	{
		$grid = new DataGrid;
		$grid->setTranslator($this->translator);
		$grid->setFilterMode('inline');
		$grid->setDataSource($this->userRepository->getAllUserRoles())
			->setPrimaryKey('id');

		$grid->addColumnText('username', 'User')
			->setFilterText();

		$grid->addColumnText('roles', 'Roles')
			->setFilterText();

		// A row has a menu of three dots with Edit and Delete of that row; the bar under the table works with the rows
		// chosen by their checkboxes or by a click anywhere on a row.
		$grid->addActionEdit(fn(int $id) => $this->handleEdit($id))
			->setVisible($this->isAllowed('edit'));
		$grid->addActionDelete(fn(int $id) => $this->handleDelete([$id]))
			->setVisible($this->isAllowed('delete'));
		$grid->setRowClickAction('select');
		$grid->addBulkActionExport()
			->setVisible($this->isAllowed('export'));
		$grid->addBulkActionDelete(fn(array $ids) => $this->handleDelete($ids))
			->setVisible($this->isAllowed('delete'));

		// "Export" under the table: all rows of the current filters
		$grid->setExport('users.csv', button: $this->isAllowed('export'));

		return $grid;
	}


	/**
	 * The form of the roles: chosen users while adding, the user of the id while editing; its submit needs
	 * only the page, addSucceeded() and editSucceeded() check their privilege.
	 * @throws Exception
	 */
	#[View]
	protected function createComponentUsers(): Form
	{
		$form = $this->factory->create();

		if ($this->id === null) {
			// user names are data, not texts: wrapped in Html they are not translated
			$form->addMultiSelect(UsersValues::UserIds, 'Users', array_map(
				fn(string $name): Html => Html::el()->setText($name),
				$this->userRepository->getNames(),
			))
				->setHtmlAttribute('placeholder', $this->translate('Select users'))
				->setRequired('Select users');

		} else {
			// the edited user, only shown: omitted from the values, so a changed value is never used
			$form->addTextInput(UsersValues::UserName, 'Name')
				->setReadOnly()
				->setOmitted();
		}

		// role descriptions are data, not texts: wrapped in Html they are not translated
		$form->addMultiSelect(UsersValues::Roles, 'Role', array_map(
			fn(string $label): Html => Html::el()->setText($label),
			$this->getRoleOptions(),
		))
			->setHtmlAttribute('placeholder', $this->translate('Select role'));

		$form->addSubmit('send', 'Add roles');
		if ($this->id !== null) {
			$this->setEditMode($form, $this->id);
		}

		$form->onSuccess[] = $this->id === null ? $this->addSucceeded(...) : $this->editSucceeded(...);
		// errors found on the server (also those added by the handlers) are shown in the open offcanvas
		$form->onError[] = fn() => $this->redrawOffCanvas();
		return $form;
	}


	/**
	 * Takes all roles from the user, who keeps the default role "user".
	 * @throws Exception
	 * @throws Throwable
	 */
	protected function deleteItem(int $id): void
	{
		$this->userRoleRepository->setRoles($id, []);
	}


	/** @throws Exception */
	protected function getItemTitle(int $id): ?string
	{
		return $this->userRepository->table->get($id)->record()?->username;
	}


	/**
	 * The roles that can be given, by name: those of the ACL except the guest (custom ones with their title).
	 * @return array<string, string>
	 */
	private function getRoleOptions(): array
	{
		$acl = $this->getPresenter()->getUser()->getAuthorizatorIfExists();
		$titles = $this->rolesRepository->getTitles();
		$options = [];
		foreach ($acl instanceof Permission ? $acl->getRoles() : [] as $role) {
			if ($role !== Role::Guest) {
				$options[$role] = $titles[$role] ?? $role;
			}
		}

		return $options;
	}


	/**
	 * The form edits the roles of the user of the id, shown readonly.
	 * @throws Exception
	 */
	private function setEditMode(Form $form, int $id): void
	{
		$this->getFormComponent($form, 'send')?->setCaption('Edit roles');
		$this->getFormComponent($form, UsersValues::UserName)?->setValue($this->getItemTitle($id));
	}


	/**
	 * Adds the chosen roles to all chosen users, who keep the roles they have; at least one role is needed. The users
	 * are only those of the select (a form can be forged).
	 * @throws ForbiddenRequestException
	 * @throws InvalidLinkException
	 */
	private function addSucceeded(Form $form, UsersValues $values): void
	{
		$this->requireAllowed('add');
		if ($values->roles === []) {
			$form->addError('Select role');
			return;
		}

		try {
			$this->userRoleRepository->addRoles($values->userIds, $values->roles);

		} catch (Throwable $e) {
			Debugger::log($e, ILogger::EXCEPTION);
			$form->addError('Unknown status code.');
			return;
		}

		$this->addFlashMessage('Roles added.', Alert::Success);
		$this->addRedraw($this->snippetMessage);

		$form->reset();
		$this->closeDialogs();
		$this['dataGrid']->redrawDataGrid();
	}


	/**
	 * Sets the roles of the user of the persistent id, who must exist (a URL can be forged).
	 * @throws Exception
	 * @throws BadRequestException
	 * @throws ForbiddenRequestException
	 * @throws InvalidLinkException
	 */
	private function editSucceeded(Form $form, UsersValues $values): void
	{
		$this->requireAllowed('edit');
		$id = (int) $this->id;
		$this->getItemTitle($id) ?? $this->error();
		try {
			$this->userRoleRepository->setRoles($id, $values->roles);

		} catch (\Throwable $e) {
			Debugger::log($e, ILogger::EXCEPTION);
			$form->addError('Unknown status code.');
			return;
		}

		$this->addFlashMessage('Update successful.', Alert::Success);
		$this->addRedraw($this->snippetMessage);

		$this->id = null;
		$form->reset();
		$this->closeDialogs();
		$this['dataGrid']->redrawDataGrid();
	}
}
