<?php

namespace App\Controller\Admin;

use App\Entity\JournalEntry;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journal notes their owners chose to show under a quest, with a switch to take one off the site.
 * Private entries are never listed and cannot be opened here, not even by their number in the address.
 * Notes are never edited or deleted here.
 *
 * @extends AbstractCrudController<JournalEntry>
 */
final class JournalNoteCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return JournalEntry::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Публична бележка')
            ->setEntityLabelInPlural('Публични бележки')
            ->setPageTitle(Crud::PAGE_EDIT, 'Публична бележка')
            ->setDefaultSort(['id' => 'DESC'])
            ->setSearchFields(['note', 'questTitle', 'user.displayName'])
            ->setPaginatorPageSize(50)
            ->setHelp(Crud::PAGE_INDEX, 'Тук са само бележките от дневниците, които авторите им сами са показали под куест. Те се появяват на сайта веднага, без одобрение. Скрита бележка изчезва от страницата на куеста, остава в дневника на автора си и може да бъде върната оттук. Личните бележки не се виждат никъде в администрацията.');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::DETAIL, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('isHidden', 'Скрита'));
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->andWhere('entity.isPublic = true')
            ->andWhere('entity.note IS NOT NULL');
    }

    /** Also the address the "Скрита" switch calls. A private entry does not exist as far as the admin is concerned. */
    public function edit(AdminContext $context): KeyValueStore|Response
    {
        $entry = $context->getEntity()->getInstance();
        if (!$entry instanceof JournalEntry || !$entry->isOfferedToPublic()) {
            throw $this->createNotFoundException('Няма такава публична бележка.');
        }

        return parent::edit($context);
    }

    public function configureFields(string $pageName): iterable
    {
        $readOnly = ['disabled' => true];

        yield DateField::new('completedOn', 'Дата')->setFormTypeOptions($readOnly);
        yield TextField::new('questTitle', 'Куест')->setFormTypeOptions($readOnly);
        yield TextField::new('publicAuthor', 'Име')->onlyOnIndex()->setSortable(false);
        yield TextareaField::new('note', 'Бележка')->setMaxLength(160)->setFormTypeOptions($readOnly);
        yield BooleanField::new('isHidden', 'Скрита')->renderAsSwitch(Crud::PAGE_INDEX === $pageName);
    }
}
