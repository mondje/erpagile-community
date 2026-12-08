<?php

declare(strict_types=1);

namespace App\Modules\Admin\Seed;

use App\Core\View\DescriptorSeeder;
use App\Core\View\ViewKit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Descripteurs de l'administration de l'instance : sociétés et comptes utilisateurs.
 *
 * Les comptes étaient rangés dans le module RH ; ils relèvent de l'accès à
 * l'ERP, pas de la gestion du personnel (un prestataire a un compte sans être
 * employé). Le dossier employé, lui, est dans le module RH et peut pointer
 * vers un compte.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class AdminViewSeeder
{
    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::views($em, 'admin', array_merge(
            $this->audit(),
            ViewKit::resource([
                'resource' => 'companies',
                'endpoint' => '/api/companies',
                'perm' => 'companies',
                'title' => 'Sociétés',
                'new' => 'Nouvelle société',
                'edit' => 'Modifier la société',
                'record' => 'Société',
                'titleField' => 'name',
                'search' => 'Rechercher une société',
                'sort' => ['name', 'asc'],
                'columns' => [
                    ['name' => 'name', 'label' => 'Raison sociale', 'type' => 'text', 'sortable' => true, 'avatar' => true, 'imageField' => 'logo'],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                    ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                    ['name' => 'website', 'label' => 'Site web', 'type' => 'url'],
                    ['name' => 'countryCode', 'label' => 'Pays', 'type' => 'badge', 'enum' => 'country', 'sortable' => true],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                    ['name' => 'createdAt', 'label' => 'Créée le', 'type' => 'date', 'sortable' => true],
                ],
                'form' => [
                    ['label' => 'Identité', 'columns' => 2, 'fields' => [
                        ['name' => 'name', 'label' => 'Raison sociale', 'type' => 'text', 'required' => true, 'colspan' => 2],
                        ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                        ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                        ['name' => 'website', 'label' => 'Site web', 'type' => 'text', 'colspan' => 2],
                        ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'colspan' => 2, 'rows' => 3],
                        ['name' => 'logo', 'label' => 'Logo', 'type' => 'image', 'hint' => 'PNG ou JPEG, 2 Mo au plus. Imprimé en tête des factures, devis, bons de commande, bulletins et états.', 'colspan' => 2],
                    ]],
                    // Le pays désigne le pack pays : plan comptable, taxes,
                    // identifiants légaux et paie donnés à la création.
                    ['label' => 'Pays et devise', 'columns' => 2, 'fields' => [
                        ['name' => 'countryCode', 'label' => 'Pays', 'type' => 'select', 'enum' => 'country', 'required' => true, 'hint' => 'Détermine le plan comptable, les taxes, les mentions légales et la paie proposés à la création de la société.'],
                        ['name' => 'currency', 'label' => 'Devise de tenue des comptes', 'type' => 'select', 'enum' => 'currency', 'required' => true],
                    ]],
                    ['label' => 'Adresse', 'columns' => 2, 'fields' => [
                        ['name' => 'address', 'label' => 'Adresse', 'type' => 'textarea', 'rows' => 2, 'colspan' => 2],
                        ['name' => 'address2', 'label' => 'Complément', 'type' => 'textarea', 'rows' => 2, 'colspan' => 2],
                        ['name' => 'city', 'label' => 'Ville', 'type' => 'text', 'colspan' => 2],
                    ]],
                    // Imprimé en en-tête et en pied des factures, devis et bons de commande.
                    ['label' => 'Mentions légales', 'columns' => 2, 'fields' => [
                        // Libellés génériques ; le pack du pays choisi les remplace (RCCM, NCC, NINEA…).
                        ['name' => 'tradeRegister', 'label' => 'Registre du commerce', 'type' => 'text', 'legal' => 'tradeRegister', 'legalBy' => 'countryCode'],
                        ['name' => 'taxId', 'label' => 'Identifiant fiscal', 'type' => 'text', 'legal' => 'taxId', 'legalBy' => 'countryCode'],
                        ['name' => 'taxRegime', 'label' => 'Régime d\'imposition', 'type' => 'text', 'legal' => 'taxRegime', 'legalBy' => 'countryCode'],
                        ['name' => 'bankDetails', 'label' => 'Coordonnées bancaires', 'type' => 'textarea', 'rows' => 2, 'colspan' => 2],
                        ['name' => 'documentFooter', 'label' => 'Mentions de pied de page', 'type' => 'textarea', 'rows' => 2, 'colspan' => 2],
                    ]],
                ],
            ]),
            ViewKit::resource([
                'resource' => 'users',
                'endpoint' => '/api/users',
                'perm' => 'users',
                'title' => 'Utilisateurs',
                'new' => 'Nouvel utilisateur',
                'edit' => 'Modifier l\'utilisateur',
                'record' => 'Utilisateur',
                'titleField' => 'username',
                'image' => 'photo',
                'sort' => ['createdAt', 'desc'],
                'columns' => [
                    ['name' => 'firstName', 'label' => 'Prénom', 'type' => 'text', 'sortable' => true, 'avatar' => true, 'imageField' => 'photo'],
                    ['name' => 'lastName', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'sortable' => true],
                    ['name' => 'username', 'label' => 'Identifiant', 'type' => 'text', 'sortable' => true],
                    ['name' => 'userType', 'label' => 'Profil', 'type' => 'badge', 'enum' => 'user_type', 'badgeMap' => ['admin' => 'accent', 'manager' => 'info', 'user' => 'neutral']],
                    ['name' => 'isActive', 'label' => 'Actif', 'type' => 'boolean'],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'date', 'sortable' => true],
                ],
                'filters' => [
                    ['name' => 'userType', 'label' => 'Profil', 'type' => 'select', 'enum' => 'user_type'],
                ],
                // Droits d'accès (niveau par module, sociétés) : écran dédié.
                'transitions' => [
                    ['label' => 'Droits d\'accès', 'type' => 'link', 'route' => '/admin/users/{id}/access', 'permission' => 'edit_users', 'variant' => 'primary', 'icon' => 'shield'],
                ],
                'form' => [
                    ['label' => 'Identité', 'columns' => 2, 'fields' => [
                        ['name' => 'firstName', 'label' => 'Prénom', 'type' => 'text', 'required' => true],
                        ['name' => 'lastName', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                        ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => true],
                        ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text', 'required' => true],
                        ['name' => 'jobTitle', 'label' => 'Fonction', 'type' => 'text'],
                        ['name' => 'address', 'label' => 'Adresse', 'type' => 'text'],
                        ['name' => 'photo', 'label' => 'Photo de profil', 'type' => 'image', 'hint' => 'PNG, JPEG ou WebP, 2 Mo au plus. Sans photo : celle de la fiche d\'employé reliée, sinon les initiales.', 'colspan' => 2],
                    ]],
                    ['label' => 'Accès', 'columns' => 2, 'fields' => [
                        ['name' => 'username', 'label' => 'Identifiant', 'type' => 'text', 'required' => true],
                        ['name' => 'password', 'label' => 'Mot de passe', 'type' => 'password', 'hint' => 'Laisser vide pour conserver le mot de passe actuel.'],
                        ['name' => 'userType', 'label' => 'Profil', 'type' => 'select', 'enum' => 'user_type', 'required' => true],
                        // Coché par défaut : un compte créé décoché ne pouvait pas se connecter.
                        ['name' => 'isActive', 'label' => 'Compte actif', 'type' => 'boolean', 'default' => true, 'hint' => 'Décochez pour suspendre l\'accès sans supprimer le compte.'],
                    ]],
                ],
                'detail' => [
                    ['label' => 'Identité', 'columns' => 2, 'fields' => [
                        ['name' => 'firstName', 'label' => 'Prénom', 'type' => 'text'],
                        ['name' => 'lastName', 'label' => 'Nom', 'type' => 'text'],
                        ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                        ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                        ['name' => 'jobTitle', 'label' => 'Fonction', 'type' => 'text'],
                    ]],
                    ['label' => 'Accès', 'columns' => 2, 'fields' => [
                        ['name' => 'username', 'label' => 'Identifiant', 'type' => 'text'],
                        ['name' => 'userType', 'label' => 'Profil', 'type' => 'badge', 'enum' => 'user_type', 'badgeMap' => ['admin' => 'accent', 'manager' => 'info', 'user' => 'neutral']],
                        ['name' => 'isActive', 'label' => 'Compte actif', 'type' => 'boolean'],
                        ['name' => 'defaultCompany.name', 'label' => 'Société par défaut', 'type' => 'text'],
                    ]],
                ],
            ]),
        ));
    }

    /**
     * Journal d'audit, en lecture seule : ni création, ni modification, ni
     * suppression. Réservé au niveau Administration (manage_audit).
     *
     * @return list<array<string, mixed>>
     */
    private function audit(): array
    {
        $actions = ['create' => 'success', 'update' => 'info', 'delete' => 'danger', 'login' => 'neutral', 'login_failed' => 'warning', 'backup' => 'accent', 'restore' => 'warning', 'maintenance' => 'accent', 'import' => 'info'];
        $views = ViewKit::resource([
            'resource' => 'audit',
            'endpoint' => '/api/audit',
            'perm' => 'audit',
            'creatable' => false,
            'editable' => false,
            'title' => 'Journal d\'audit',
            'new' => '',
            'record' => 'Événement',
            'titleField' => 'entityLabel',
            'search' => 'Rechercher un enregistrement ou un utilisateur',
            'sort' => ['occurredAt', 'desc'],
            'columns' => [
                ['name' => 'occurredAt', 'label' => 'Date', 'type' => 'datetime'],
                ['name' => 'userLabel', 'label' => 'Utilisateur', 'type' => 'text', 'placeholder' => 'Système'],
                ['name' => 'action', 'label' => 'Action', 'type' => 'badge', 'enum' => 'audit_action', 'badgeMap' => $actions],
                ['name' => 'entityType', 'label' => 'Objet', 'type' => 'text'],
                ['name' => 'entityLabel', 'label' => 'Enregistrement', 'type' => 'text'],
                ['name' => 'summary', 'label' => 'Changements', 'type' => 'text'],
                ['name' => 'ipAddress', 'label' => 'Adresse IP', 'type' => 'text'],
            ],
            'filters' => [
                ['name' => 'action', 'label' => 'Action', 'type' => 'select', 'enum' => 'audit_action'],
                ['name' => 'from', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Au', 'type' => 'date'],
            ],
            'form' => [],
            'detail' => [
                ['label' => 'Événement', 'columns' => 3, 'fields' => [
                    ['name' => 'occurredAt', 'label' => 'Date', 'type' => 'datetime'],
                    ['name' => 'userLabel', 'label' => 'Utilisateur', 'type' => 'text'],
                    // Pas de pastille : la fiche en ferait une frise d'états, sans objet ici.
                    ['name' => 'action', 'label' => 'Action', 'type' => 'select', 'enum' => 'audit_action'],
                    ['name' => 'entityType', 'label' => 'Objet', 'type' => 'text'],
                    ['name' => 'entityLabel', 'label' => 'Enregistrement', 'type' => 'text'],
                    ['name' => 'entityId', 'label' => 'Identifiant', 'type' => 'text'],
                    ['name' => 'ipAddress', 'label' => 'Adresse IP', 'type' => 'text'],
                    ['name' => 'route', 'label' => 'Requête', 'type' => 'text'],
                ]],
                ['label' => 'Changements', 'fields' => [['name' => 'summary', 'label' => 'Avant → après', 'type' => 'textarea']]],
            ],
        ]);

        // Aucune écriture possible : seules la liste (et son export) et la fiche restent.
        $views = array_values(array_filter($views, static fn (array $v) => in_array($v['type'], ['list', 'detail'], true)));
        foreach ($views as &$view) {
            $view['permission'] = 'manage_audit';
            $view['actions'] = array_values(array_filter(array_map(
                static fn (array $a) => 'export' === $a['type'] ? ['permission' => 'manage_audit'] + $a : null,
                $view['actions'] ?? [],
            )));
        }
        unset($view);

        return $views;
    }
}
