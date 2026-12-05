<?php declare(strict_types=1);

namespace App\Presentation\Backend\Permission\Component\Users;

use App\Presentation\Backend\Permission\Component\BaseControl;
use App\Presentation\Backend\Permission\Component\Factory;
use App\Presentation\Backend\Permission\Component\Roles\RolesRepository;
use Dibi\Exception;
use Drago\Application\UI\Alert;
use Drago\Datagrid\DataGrid;
use Drago\Datagrid\Exception\InvalidColumnException;
use Drago\Datagrid\Exception\InvalidConfigurationException;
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
 * The roles of the users: every user is listed, one without a role has the default role "user". Users are not added
 * here, the form only edits the roles of the user of the persistent id (Nette best-practices/creating-editing-form).
 */
class UsersControl extends BaseControl
{
	/** The user whose roles are edited. */
	#[Persistent]
	public ?int $id = null;


	public function __construct(
		public Factory $factory,
		private readonly UserRepository $userRepository,
		private readonly UserRolesRepository $userRolesRepository,
		private readonly RolesRepository $rolesRepository,
	) {
		parent::__construct($this->factory);
	}


	public function render(): void
	{
		$template = $this->createRender();
		$template->setFile(__DIR__ . '/users.latte');
		$template->render();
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
			UsersValues::Roles => $this->userRolesRepository->getRoles($id),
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
		$grid->setDataSource($this->userRolesRepository->getAllUserRoles())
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
	 * The form of the roles of a user; its submit needs only the page, editSucceeded() checks the privilege.
	 * @throws Exception
	 */
	#[View]
	protected function createComponentUsers(): Form
	{
		$form = $this->factory->create();

		// the edited user, only shown: omitted from the values, so a changed value is never used
		$form->addTextInput(UsersValues::UserName, 'Name')
			->setReadOnly()
			->setOmitted();

		// role descriptions are data, not texts: wrapped in Html they are not translated
		$form->addMultiSelect(UsersValues::Roles, 'Role', array_map(
			fn(string $label): Html => Html::el()->setText($label),
			$this->getRoleOptions(),
		))
			->setHtmlAttribute('placeholder', $this->translate('Select role'));

		$form->addSubmit('send', 'Send');
		$this->setEditMode($form);
		$form->onSuccess[] = $this->editSucceeded(...);
		// errors found on the server (also those added by editSucceeded()) are shown in the open offcanvas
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
		$this->userRolesRepository->setRoles($id, []);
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
	private function setEditMode(Form $form): void
	{
		$this->getFormComponent($form, 'send')?->setCaption('Edit roles');
		if ($this->id !== null) {
			$this->getFormComponent($form, UsersValues::UserName)?->setValue($this->getItemTitle($this->id));
		}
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
			$this->userRolesRepository->setRoles($id, $values->roles);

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
