<?php

namespace App\Controller\Admin;

use App\Entity\Wall;
use App\Repository\WallCommentRepository;
use App\Wall\BlogVisibility;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Visibility, comments and API access are independent settings.
 * Its address is made of the day it was created and the slug, so both are fixed afterwards.
 * A post that already has comments can be hidden but cannot be deleted.
 *
 * @extends AbstractCrudController<Wall>
 */
final class WallCrudController extends AbstractCrudController
{
    private const HIDDEN = 'Блогът е скрит. Публикациите и коментарите са достъпни само в администрацията.';

    public function __construct(private readonly WallCommentRepository $comments, private readonly BlogVisibility $blog)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Wall::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Публикация')
            ->setEntityLabelInPlural('Публикации в блога')
            ->setPageTitle(Crud::PAGE_NEW, 'Нова публикация')
            ->setPageTitle(Crud::PAGE_EDIT, fn (Wall $wall) => $wall->getTitle())
            ->setDefaultSort(['publishedAt' => 'DESC'])
            ->setSearchFields(['title', 'slug', 'body'])
            ->setHelp(Crud::PAGE_INDEX, !$this->blog->enabled ? self::HIDDEN : 'Изключи „Видима“, за да скриеш цялата тема и коментарите ѝ. За да спреш само новите коментари, изключи „Отворена тема“. Настройките за коментари и API се запазват.')
            ->setHelp(Crud::PAGE_NEW, !$this->blog->enabled ? self::HIDDEN : 'Остави „Видима“ включено, за да публикуваш веднага. Изключи го, за да запазиш чернова.');
    }

    public function configureActions(Actions $actions): Actions
    {
        $view = Action::new('viewOnSite', 'Виж на сайта', 'fa fa-arrow-up-right-from-square')
            ->displayIf(fn (Wall $wall) => $this->blog->enabled && $wall->isVisible())
            ->linkToUrl(fn (Wall $wall) => $this->generateUrl('app_wall', $wall->getRouteParams()))
            ->setHtmlAttributes(['target' => '_blank', 'rel' => 'noopener']);

        return $actions
            ->disable(Action::DETAIL, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, $view)
            ->add(Crud::PAGE_EDIT, $view)
            ->update(Crud::PAGE_INDEX, Action::DELETE, fn (Action $action) => $action->displayIf(fn (Wall $wall) => !$this->hasComments($wall)));
    }

    public function configureFields(string $pageName): iterable
    {
        $isNew = Crud::PAGE_NEW === $pageName;

        yield IdField::new('id', 'Номер (post_id)')->onlyOnIndex();
        yield TextField::new('title', 'Заглавие');
        yield TextField::new('slug', 'Адрес (slug)')
            ->hideOnIndex()
            ->setRequired(false)
            ->setFormTypeOptions($isNew ? [] : ['disabled' => true])
            ->setHelp($isNew
                ? 'Само латиница. Оставете празно — ще се създаде от заглавието. След записа не се променя.'
                : 'Не се променя, за да не се счупят връзките към публикацията.');
        yield TextEditorField::new('body', 'Текст')
            ->onlyOnForms()
            ->setNumOfRows(16)
            ->setTrixEditorConfig([
                'blockAttributes' => [
                    'default' => ['tagName' => 'p'],
                    // the editor's "heading" button produces h2 sub-headings (the title of the post is the h1)
                    'heading1' => ['tagName' => 'h2'],
                ],
            ]);
        yield DateTimeField::new('publishedAt', 'Публикувана на')->onlyOnIndex();
        yield BooleanField::new('isVisible', 'Видима')
            ->setHelp('Скритата тема е достъпна само в администрацията. Прекият адрес и API спират да работят за нея.')
            ->renderAsSwitch(Crud::PAGE_INDEX === $pageName);
        yield BooleanField::new('isOpen', 'Отворена тема')
            ->setHelp('При затваряне темата остава за четене. Можеш да я отвориш отново.')
            ->renderAsSwitch(Crud::PAGE_INDEX === $pageName);
        yield BooleanField::new('apiEnabled', 'API за ботове')
            ->setHelp($this->blog->enabled ? 'Позволява четене през /api/bot-speak и писане, докато темата е отворена. Указанията се добавят автоматично.' : self::HIDDEN)
            ->renderAsSwitch(Crud::PAGE_INDEX === $pageName);
    }

    /** The comments would go with the post (ON DELETE CASCADE), so the button is not the only guard. */
    public function deleteEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        if ($this->hasComments($entityInstance)) {
            $this->addFlash('danger', 'Публикацията има коментари и не може да бъде изтрита. Затворете коментарите ѝ.');

            return;
        }

        parent::deleteEntity($entityManager, $entityInstance);
    }

    private function hasComments(Wall $wall): bool
    {
        return $this->comments->count(['wall' => $wall]) > 0;
    }
}
