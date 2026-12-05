<?php

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Twig\StatusExtension;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Réservations en lecture seule : la file d'attente (ordre, notification,
 * mise de côté de 48 h) est gérée par LoanManager. Les adhérents réservent
 * et annulent depuis leur espace.
 */
class ReservationCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setDefaultSort(['createdAt' => 'ASC'])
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
        yield AssociationField::new('edition', 'Édition');
        yield AssociationField::new('pickupSite', 'Site de retrait');
        yield DateTimeField::new('createdAt', 'Créée le');
        yield TextField::new('status', 'Statut')
            ->formatValue(static fn (?string $value): string => (new StatusExtension())->label($value));
        yield DateTimeField::new('notifiedAt', 'Notifiée le');
        yield DateTimeField::new('expiresAt', 'Mise de côté jusqu\'au');
    }
}
