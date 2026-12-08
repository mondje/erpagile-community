<?php

declare(strict_types=1);

namespace App\Tests\Functional\Crm;

/**
 * Jeux de données couvrant les ressources écrivables du CRM.
 *
 * Partagés entre le parcours CRUD et le test de cloisonnement : les deux ont
 * besoin de créer un enregistrement de chaque ressource, et deux copies de ces
 * charges utiles divergeraient dès qu'une entité gagne un champ obligatoire —
 * l'un des tests se mettrait alors à couvrir moins que l'autre sans le dire.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
trait CrmResourceCases
{
    /**
     * Crée les dépendances qu'un enregistrement peut exiger (client, contact,
     * catégorie, utilisateur) et retourne les jeux de données du parcours.
     *
     * @return iterable<string, array{0: string, 1: array<string, mixed>, 2: array<string, mixed>}>
     */
    protected function cases(): iterable
    {
        // Nom, email et référence sont uniques par société, la base n'est pas
        // remise à zéro entre deux méthodes, et les dépendances créées ici ne
        // sont pas supprimées à la fin du parcours : sans suffixe tiré au sort,
        // la suite ne passerait que sur une base fraîchement recréée.
        $tag = bin2hex(random_bytes(4));

        $customerId = $this->createRecord('/api/customers', [
            'name' => 'Dépendance Client '.$tag,
            'type' => 'company',
            'email' => sprintf('dep-client-%s@tests.local', $tag),
        ]);

        $contactId = $this->createRecord('/api/contacts', [
            'customerId' => $customerId,
            'firstName' => 'Dépendance',
            'lastName' => 'Contact '.$tag,
            'email' => sprintf('dep-contact-%s@tests.local', $tag),
        ]);

        $categoryId = $this->createRecord('/api/products/categories', [
            'name' => 'Dépendance Catégorie '.$tag,
        ]);

        // Une campagne exige un modèle d'email : sans lui, la création échoue
        // sur une contrainte NOT NULL.
        $templateId = $this->createRecord('/api/crm/email-templates', [
            'name' => 'Dépendance Modèle '.$tag,
            'subject' => 'Objet de dépendance',
            'body' => 'Corps de dépendance',
        ]);

        $activityTypeId = $this->createRecord('/api/activities-types', [
            'name' => 'Dépendance Type '.$tag,
            'description' => 'Type de dépendance',
        ]);

        $opportunityId = $this->createRecord('/api/crm/opportunities', [
            'title' => 'Dépendance Opportunité '.$tag,
            'customerId' => $customerId,
            'contactId' => $contactId,
            'estimatedValue' => 1000,
            'currency' => 'XOF',
            'stage' => 'qualification',
            'status' => 'open',
            'probability' => 10,
        ]);

        yield 'clients' => [
            '/api/customers',
            ['name' => 'Acme SA '.$tag, 'type' => 'company', 'email' => sprintf('acme-%s@tests.local', $tag)],
            ['name' => 'Acme SARL '.$tag],
        ];

        yield 'prospects' => [
            '/api/crm/leads',
            ['firstName' => 'Ama', 'lastName' => 'Diallo '.$tag, 'email' => sprintf('ama-%s@tests.local', $tag), 'status' => 'new'],
            ['status' => 'contacted'],
        ];

        yield 'contacts' => [
            '/api/contacts',
            [
                'customerId' => $customerId,
                'firstName' => 'Yao',
                'lastName' => 'Kouamé '.$tag,
                'email' => sprintf('yao-%s@tests.local', $tag),
            ],
            ['position' => 'Directeur commercial'],
        ];

        yield 'opportunités' => [
            '/api/crm/opportunities',
            [
                'title' => 'Déploiement pilote '.$tag,
                'customerId' => $customerId,
                'contactId' => $contactId,
                'estimatedValue' => 1250000,
                'currency' => 'XOF',
                'stage' => 'qualification',
                'status' => 'open',
                'probability' => 35,
            ],
            ['probability' => 70],
        ];

        yield 'catégories de produits' => [
            '/api/products/categories',
            ['name' => 'Licences '.$tag],
            ['name' => 'Licences logicielles '.$tag],
        ];

        yield 'produits' => [
            '/api/products',
            ['name' => 'Licence annuelle '.$tag, 'sku' => 'LIC-AN-'.$tag, 'price' => 450000, 'currency' => 'XOF', 'categoryId' => $categoryId],
            ['price' => 500000],
        ];

        yield 'campagnes' => [
            '/api/campaigns',
            ['name' => 'Lancement T4 '.$tag, 'startDate' => '2026-10-01', 'emailTemplateId' => $templateId],
            ['name' => 'Lancement T4 — révisé '.$tag],
        ];

        yield 'devis' => [
            '/api/quotes',
            ['customerId' => $customerId, 'contactId' => $contactId, 'currency' => 'XOF'],
            ['subject' => 'Objet révisé'],
        ];

        yield 'bons de commande' => [
            '/api/sales-orders',
            ['customerId' => $customerId, 'contactId' => $contactId, 'currency' => 'XOF'],
            ['subject' => 'Objet révisé'],
        ];

        yield 'interactions' => [
            '/api/crm/customer-interactions',
            [
                'customerId' => $customerId,
                'contactId' => $contactId,
                'type' => 'call',
                'title' => 'Appel de qualification '.$tag,
                'interactionDate' => '2026-09-22T10:00:00',
                'duration' => '30 min',
                'outcome' => 'À rappeler',
            ],
            ['outcome' => 'Devis envoyé'],
        ];

        yield 'activités' => [
            '/api/activities',
            [
                'title' => 'Relancer le client '.$tag,
                'activityTypeId' => $activityTypeId,
                'opportunityId' => $opportunityId,
                'dueDate' => '2026-10-15',
                'description' => 'Appeler avant vendredi',
                'done' => false,
            ],
            ['done' => true],
        ];

        yield 'types d\'activité' => [
            '/api/activities-types',
            ['name' => 'Visite sur site '.$tag, 'description' => 'Déplacement chez le client'],
            ['description' => 'Déplacement révisé'],
        ];

        yield 'modèles d\'email' => [
            '/api/crm/email-templates',
            ['name' => 'Relance T4 '.$tag, 'subject' => 'Votre devis', 'body' => 'Bonjour,'],
            ['subject' => 'Votre devis — relance'],
        ];
    }
}
