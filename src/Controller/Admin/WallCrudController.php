<?php

namespace App\Controller\Admin;

use App\Entity\Wall;
use App\Repository\WallCommentRepository;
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
 * Posts of the blog ("Блог" in the footer of the site). A new post is on the site at once.
 * Its address is made of the day it was created and the slug, so both are fixed afterwards.
 * A post that already has comments cannot be deleted, only closed for new ones.
 *
 * @extends AbstractCrudController<Wall>
 */
final class WallCrudController extends AbstractCrudController
{
    public function __construct(private readonly WallCommentRepository $comments)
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
            ->setHelp(Crud::PAGE_INDEX, 'Новата публикация се появява на сайта веднага, в началото на „Блог“. Адресът ѝ се образува от деня на създаване и от краткото име (slug) и после не се променя. Публикация с коментари не се изтрива — коментарите ѝ се затварят. Номерът в първата колона е този, който ботовете подават на /api/bot-speak в полето "post_id"; страницата на публикацията го показва сама под текста.')
            ->setHelp(Crud::PAGE_NEW, 'Публикацията се появява на сайта веднага след записа.');
    }

    public function configureActions(Actions $actions): Actions
    {
        $view = Action::new('viewOnSite', 'Виж на сайта', 'fa fa-arrow-up-right-from-square')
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
        yield BooleanField::new('isOpen', 'Отворена за коментари')->renderAsSwitch(Crud::PAGE_INDEX === $pageName);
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
