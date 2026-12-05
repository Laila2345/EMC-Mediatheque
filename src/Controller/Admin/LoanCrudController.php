<?php

namespace App\Controller\Admin;

use App\Entity\Loan;
use App\Twig\StatusExtension;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Emprunts en lecture seule dans le back-office : un emprunt se crée, se prolonge
 * et se clôture uniquement depuis l'espace bibliothécaire, qui passe par
 * LoanManager et applique toutes les règles métier (dont le verrou contre
 * les prêts simultanés). Créer un Loan directement ici contournerait ces règles.
 */
class LoanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Emprunt')
            ->setEntityLabelInPlural('Emprunts')
            ->setDefaultSort(['loanDate' => 'DESC'])
            ->setDateTimeFormat('dd/MM/yyyy HH:mm');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id');
        yield AssociationField::new('member', 'Adhérent');
        yield AssociationField::new('copy', 'Exemplaire');
        yield DateTimeField::new('loanDate', 'Emprunté le');
        yield DateTimeField::new('dueDate', 'À rendre le');
        yield DateTimeField::new('returnDate', 'Rendu le');
        yield TextField::new('status', 'Statut')
            ->formatValue(static fn (?string $value): string => (new StatusExtension())->label($value));
        yield IntegerField::new('renewalCount', 'Prolongations');
    }
}
