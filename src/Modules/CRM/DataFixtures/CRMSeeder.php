<?php

declare(strict_types=1);

namespace App\Modules\CRM\DataFixtures;

use App\Entity\Company;
use App\Modules\CRM\Domain\Entity\ActivityType;
use App\Modules\CRM\Domain\Entity\Campaign;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\CustomerInteraction;
use App\Modules\CRM\Domain\Entity\EmailTemplate;
use App\Modules\CRM\Domain\Entity\Lead;
use App\Modules\CRM\Domain\Entity\Opportunity;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\CRM\Domain\Entity\ProductCategory;
use App\Modules\CRM\Domain\Entity\Quote;
use App\Modules\CRM\Domain\Entity\QuoteItem;
use App\Modules\CRM\Domain\Entity\SalesOrder;
use App\Modules\CRM\Domain\Entity\SalesOrderItem;
use App\Shared\Enum\CampaignStatus;
use App\Shared\Enum\CustomerType;
use App\Shared\Enum\InteractionType;
use App\Shared\Enum\LeadStatus;
use App\Shared\Enum\OpportunityStage;
use App\Shared\Enum\OpportunityStatus;
use App\Shared\Enum\QuoteStatus;
use App\Shared\Enum\SalesOrderStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class CRMSeeder
{
    public function run(EntityManagerInterface $em): void
    {
        // Get a default company (first one) or create a default if none exists
        $company = $em->getRepository(Company::class)->findOneBy([], ['id' => 'ASC']);
        if (!$company) {
            $company = new Company();
            $company->setName('Default Company');
            $em->persist($company);
            $em->flush();
        }

        // Purge des données existantes de cette société, des entités dépendantes
        // vers leurs dépendances. L'ordre suit le graphe réel des clés
        // étrangères : la liste précédente ignorait les devis, les commandes,
        // leurs lignes, les activités et les historiques de statut, si bien que
        // l'installation du module échouait dès qu'une de ces tables portait une
        // ligne — un devis retenait son contact. Campaign passe aussi avant
        // EmailTemplate, qu'elle référence.
        $purgeOrder = [
            'QuoteItem',
            'SalesOrderItem',
            'Quote',
            'SalesOrder',
            'StatusHistory',
            'Activity',
            'CustomerInteraction',
            'Lead',
            'Opportunity',
            'Contact',
            'Customer',
            'Campaign',
            'EmailTemplate',
            'Product',
            'ProductCategory',
            'ActivityType',
        ];

        // Une suppression en DQL ne touche jamais une table de jointure : les liens
        // campagne–contact survivraient à la purge et leur clé étrangère
        // interdirait de supprimer les contacts. On les retire d'abord, en SQL.
        $em->getConnection()->executeStatement(
            'DELETE FROM crm_campaign_contacts WHERE campaign_id IN ('
            .'SELECT id FROM crm_campaigns WHERE company_id = ? OR company_id IS NULL)',
            [$company->getId()]
        );

        foreach ($purgeOrder as $entity) {
            // On inclut les lignes sans société : d'anciens jeux de démo en ont laissé
            // avec company_id NULL, et elles bloquent la purge des entités qu'elles
            // référencent (une interaction orpheline retient son opportunité).
            $em->createQueryBuilder()
                ->delete('App\Modules\CRM\Domain\Entity\\'.$entity, 'e')
                ->where('e.company = :company')
                ->orWhere('e.company IS NULL')
                ->setParameter('company', $company)
                ->getQuery()
                ->execute();
        }

        // Seed lead data
        $lead1 = new Lead();
        $lead1->setFirstName('John');
        $lead1->setLastName('Doe');
        $lead1->setEmail('john.doe@example.com');
        $lead1->setPhone('+1234567890');
        $lead1->setJobTitle('Sales Manager');
        $lead1->setWebsite('https://johndoe.com');
        $lead1->setSource('Website');
        $lead1->setStatus(LeadStatus::NEW);
        $lead1->setEstimatedValue(5000.00);
        $lead1->setDescription('Potential client interested in enterprise solution');
        $lead1->setCompany($company);

        $lead2 = new Lead();
        $lead2->setFirstName('Jane');
        $lead2->setLastName('Smith');
        $lead2->setEmail('jane.smith@test.com');
        $lead2->setPhone('+0987654321');
        $lead2->setJobTitle('Marketing Director');
        $lead2->setSource('Referral');
        $lead2->setStatus(LeadStatus::CONTACTED);
        $lead2->setEstimatedValue(7500.00);
        $lead2->setDescription('Looking for CRM solution for marketing team');
        $lead2->setCompany($company);

        $em->persist($lead1);
        $em->persist($lead2);
        $em->flush();

        // Seed contact and customer data for opportunities
        $contact1 = new Contact();
        $contact1->setFirstName('John');
        $contact1->setLastName('Doe');
        $contact1->setEmail('john.doe@example.com');
        $contact1->setPhone('+1234567890');
        $contact1->setPosition('Sales Manager');
        $contact1->setCompany($company);

        $customer1 = new Customer();
        $customer1->setName('Doe Enterprises');
        // Une raison sociale reste au type individuel par défaut si personne ne
        // pose le type explicitement — c'est ce qui produisait le badge
        // « Particulier » sur des entreprises dans la liste des clients.
        $customer1->setType(CustomerType::COMPANY);
        $customer1->setEmail('info@doe-enterprises.com');
        $customer1->setPhone('+1234567890');
        $customer1->setAddress('123 Business Ave, Business City');
        $customer1->setCompany($company);
        $customer1->setContact($contact1);
        $contact1->setCustomer($customer1);

        $contact2 = new Contact();
        $contact2->setFirstName('Jane');
        $contact2->setLastName('Smith');
        $contact2->setEmail('jane.smith@test.com');
        $contact2->setPhone('+0987654321');
        $contact2->setPosition('Marketing Director');
        $contact2->setCompany($company);

        $customer2 = new Customer();
        $customer2->setName('Smith Marketing Inc');
        $customer2->setType(CustomerType::COMPANY);
        $customer2->setEmail('contact@smith-marketing.com');
        $customer2->setPhone('+0987654321');
        $customer2->setAddress('456 Marketing Blvd, Market Town');
        $customer2->setCompany($company);
        $customer2->setContact($contact2);
        $contact2->setCustomer($customer2);

        $em->persist($contact1);
        $em->persist($customer1);
        $em->persist($contact2);
        $em->persist($customer2);
        $em->flush();

        // Seed opportunity data
        $opportunity1 = new Opportunity();
        $opportunity1->setTitle('Enterprise Software License');
        $opportunity1->setDescription('Sale of enterprise software package to Doe Enterprises');
        $opportunity1->setEstimatedValue(50000.00);
        $opportunity1->setStage(OpportunityStage::QUALIFICATION);
        $opportunity1->setStatus(OpportunityStatus::OPEN);
        $opportunity1->setContact($contact1);
        $opportunity1->setCustomer($customer1);
        $opportunity1->setCompany($company);
        // Probability will be set automatically by service based on stage

        $opportunity2 = new Opportunity();
        $opportunity2->setTitle('Marketing Automation Implementation');
        $opportunity2->setDescription('Implementation of marketing automation platform for Smith Marketing');
        $opportunity2->setEstimatedValue(75000.00);
        $opportunity2->setStage(OpportunityStage::PROPOSAL);
        $opportunity2->setStatus(OpportunityStatus::OPEN);
        $opportunity2->setContact($contact2);
        $opportunity2->setCustomer($customer2);
        $opportunity2->setCompany($company);
        // Probability will be set automatically by service based on stage

        $em->persist($opportunity1);
        $em->persist($opportunity2);
        $em->flush();

        // Seed email template data
        $emailTemplate1 = new EmailTemplate();
        $emailTemplate1->setName('Welcome Newsletter');
        $emailTemplate1->setSubject('Welcome to our CRM platform!');
        $emailTemplate1->setBody('<h1>Welcome!</h1><p>Thank you for choosing our CRM solution. We\'re excited to help you manage your customer relationships more effectively.</p>');
        $emailTemplate1->setCompany($company);

        $emailTemplate2 = new EmailTemplate();
        $emailTemplate2->setName('Product Update');
        $emailTemplate2->setSubject('New features in our latest release');
        $emailTemplate2->setBody('<h1>Latest Product Update</h1><p>Check out the new features in our CRM platform that will help you boost productivity and close more deals.</p>');
        $emailTemplate2->setCompany($company);

        $em->persist($emailTemplate1);
        $em->persist($emailTemplate2);
        $em->flush();

        // Seed campaign data
        $campaign1 = new Campaign();
        $campaign1->setName('Q3 Welcome Campaign');
        $campaign1->setDescription('Welcome new leads with a series of informative emails');
        $campaign1->setStartDate(new \DateTimeImmutable('2026-09-01 00:00:00'));
        $campaign1->setEndDate(new \DateTimeImmutable('2026-09-30 23:59:59'));
        $campaign1->setStatus(CampaignStatus::DRAFT);
        $campaign1->setEmailTemplate($emailTemplate1);
        $campaign1->setCompany($company);
        // Add target contacts
        $campaign1->addTargetContact($contact1);
        $campaign1->addTargetContact($contact2);

        $campaign2 = new Campaign();
        $campaign2->setName('Product Update Announcement');
        $campaign2->setDescription('Announce latest product features to existing customers');
        $campaign2->setStartDate(new \DateTimeImmutable('2026-09-15 00:00:00'));
        $campaign2->setEndDate(new \DateTimeImmutable('2026-09-15 23:59:59'));
        $campaign2->setStatus(CampaignStatus::DRAFT);
        $campaign2->setEmailTemplate($emailTemplate2);
        $campaign2->setCompany($company);
        // Add target contacts
        $campaign2->addTargetContact($contact1); // Just John Doe for this one

        $em->persist($campaign1);
        $em->persist($campaign2);
        $em->flush();

        // Seed product category data
        $category1 = new ProductCategory();
        $category1->setName('Hardware');
        $category1->setDescription('Computer hardware and peripherals');
        $category1->setCompany($company);

        $category2 = new ProductCategory();
        $category2->setName('Software');
        $category2->setDescription('Software applications and licenses');
        $category2->setCompany($company);

        $category3 = new ProductCategory();
        $category3->setName('Services');
        $category3->setDescription('Consulting, implementation, and support services');
        $category3->setCompany($company);

        $em->persist($category1);
        $em->persist($category2);
        $em->persist($category3);
        $em->flush();

        // Seed product data
        $product1 = new Product();
        $product1->setName('Laptop Computer');
        $product1->setDescription('High-performance laptop for business use');
        $product1->setSku('LAPTOP-001');
        $product1->setBarcode('1234567890123');
        $product1->setPrice(1299.99);
        $product1->setCurrency('USD');
        $product1->setCategory($category1);
        $product1->setCompany($company);

        $product2 = new Product();
        $product2->setName('CRM Software License');
        $product2->setDescription('Annual license for our CRM platform');
        $product2->setSku('CRM-LIC-001');
        $product2->setBarcode('1234567890124');
        $product2->setPrice(999.00);
        $product2->setCurrency('USD');
        $product2->setCategory($category2);
        $product2->setCompany($company);

        $product3 = new Product();
        $product3->setName('Implementation Services');
        $product3->setDescription('Full implementation and training services');
        $product3->setSku('IMPL-SVC-001');
        $product3->setBarcode('1234567890125');
        $product3->setPrice(5000.00);
        $product3->setCurrency('USD');
        $product3->setCategory($category3);
        $product3->setCompany($company);

        $em->persist($product1);
        $em->persist($product2);
        $em->persist($product3);
        $em->flush();

        // Seed interaction data
        $interaction1 = new CustomerInteraction();
        $interaction1->setType(InteractionType::CALL);
        $interaction1->setTitle('Initial Discovery Call');
        $interaction1->setDescription('Discussed customer needs and pain points for CRM solution');
        $interaction1->setInteractionDate(new \DateTimeImmutable('2026-08-20 10:00:00'));
        $interaction1->setDuration('45 minutes');
        $interaction1->setCustomer($customer1);
        $interaction1->setContact($contact1);
        $interaction1->setOutcome('Successful - Follow up scheduled');

        $interaction2 = new CustomerInteraction();
        $interaction2->setType(InteractionType::EMAIL);
        $interaction2->setTitle('Follow-up Email');
        $interaction2->setDescription('Sent proposal and pricing information');
        $interaction2->setInteractionDate(new \DateTimeImmutable('2026-08-22 14:30:00'));
        $interaction2->setDuration('15 minutes');
        $interaction2->setCustomer($customer1);
        $interaction2->setContact($contact1);
        $interaction2->setOutcome('Email sent - Awaiting response');

        $interaction3 = new CustomerInteraction();
        $interaction3->setType(InteractionType::MEETING);
        $interaction3->setTitle('Product Demo');
        $interaction3->setDescription('Demonstrated CRM features and capabilities');
        $interaction3->setInteractionDate(new \DateTimeImmutable('2026-08-23 11:00:00'));
        $interaction3->setDuration('1 hour');
        $interaction3->setCustomer($customer2);
        $interaction3->setContact($contact2);
        $interaction3->setOpportunity($opportunity2);
        $interaction3->setOutcome('Demo well received - Customer interested');

        $em->persist($interaction1);
        $em->persist($interaction2);
        $em->persist($interaction3);
        $em->flush();

        // Seed quote data
        $quote1 = new Quote();
        $quote1->setQuoteNumber('QT-2026-001');
        $quote1->setSubject('Enterprise Software License Quote');
        $quote1->setDescription('Quote for enterprise software package including implementation services');
        $quote1->setIssueDate(new \DateTimeImmutable('2026-08-24'));
        $quote1->setExpiryDate(new \DateTimeImmutable('2026-09-23')); // 30 days from issue date
        $quote1->setStatus(QuoteStatus::DRAFT->value);
        $quote1->setCurrency('USD');
        $quote1->setContact($contact1);
        $quote1->setCustomer($customer1);
        $quote1->setCompany($company);

        // Add items to quote
        $quoteItem1 = new QuoteItem();
        $quoteItem1->setDescription('CRM Software License - Annual');
        $quoteItem1->setQuantity(1);
        $quoteItem1->setUnitPrice(999.00);
        $quoteItem1->setDiscount(0);
        $quoteItem1->setProduct($product2); // CRM Software License
        $quoteItem1->setCurrency('USD');
        $quoteItem1->setQuote($quote1);

        $quoteItem2 = new QuoteItem();
        $quoteItem2->setDescription('Implementation Services');
        $quoteItem2->setQuantity(1);
        $quoteItem2->setUnitPrice(5000.00);
        $quoteItem2->setDiscount(0);
        $quoteItem2->setProduct($product3); // Implementation Services
        $quoteItem2->setCurrency('USD');
        $quoteItem2->setQuote($quote1);

        $quote2 = new Quote();
        $quote2->setQuoteNumber('QT-2026-002');
        $quote2->setSubject('Marketing Automation Implementation');
        $quote2->setDescription('Quote for marketing automation platform implementation');
        $quote2->setIssueDate(new \DateTimeImmutable('2026-08-24'));
        $quote2->setExpiryDate(new \DateTimeImmutable('2026-09-23'));
        $quote2->setStatus(QuoteStatus::SENT->value);
        $quote2->setCurrency('USD');
        $quote2->setContact($contact2);
        $quote2->setCustomer($customer2);
        $quote2->setCompany($company);

        // Add items to quote
        $quoteItem3 = new QuoteItem();
        $quoteItem3->setDescription('Enterprise Software Package');
        $quoteItem3->setQuantity(1);
        $quoteItem3->setUnitPrice(12000.00);
        $quoteItem3->setDiscount(10); // 10% discount
        $quoteItem3->setProduct($product1); // High-end laptop bundle as example
        $quoteItem3->setCurrency('USD');
        $quoteItem3->setQuote($quote2);

        $em->persist($quote1);
        $em->persist($quoteItem1);
        $em->persist($quoteItem2);
        $em->persist($quote2);
        $em->persist($quoteItem3);
        $em->flush();

        // Recalculate quote totals
        $quote1->recalculateTotals();
        $quote2->recalculateTotals();
        $em->flush();

        // Seed sales order data
        $salesOrder1 = new SalesOrder();
        $salesOrder1->setOrderNumber('SO-2026-001');
        $salesOrder1->setSubject('Enterprise Software License Order');
        $salesOrder1->setDescription('Order for enterprise software package including implementation services');
        $salesOrder1->setOrderDate(new \DateTimeImmutable('2026-08-25'));
        $salesOrder1->setDeliveryDate(new \DateTimeImmutable('2026-09-05')); // 2 weeks delivery
        $salesOrder1->setStatus(SalesOrderStatus::CONFIRMED->value);
        $salesOrder1->setCurrency('USD');
        $salesOrder1->setContact($contact1);
        $salesOrder1->setCustomer($customer1);
        $salesOrder1->setCompany($company);

        // Add items to sales order
        $salesOrderItem1 = new SalesOrderItem();
        $salesOrderItem1->setDescription('CRM Software License - Annual');
        $salesOrderItem1->setQuantity(1);
        $salesOrderItem1->setUnitPrice(999.00);
        $salesOrderItem1->setDiscount(0);
        $salesOrderItem1->setProduct($product2); // CRM Software License
        $salesOrderItem1->setCurrency('USD');
        $salesOrderItem1->setSalesOrder($salesOrder1);

        $salesOrderItem2 = new SalesOrderItem();
        $salesOrderItem2->setDescription('Implementation Services');
        $salesOrderItem2->setQuantity(1);
        $salesOrderItem2->setUnitPrice(5000.00);
        $salesOrderItem2->setDiscount(0);
        $salesOrderItem2->setProduct($product3); // Implementation Services
        $salesOrderItem2->setCurrency('USD');
        $salesOrderItem2->setSalesOrder($salesOrder1);

        $em->persist($salesOrder1);
        $em->persist($salesOrderItem1);
        $em->persist($salesOrderItem2);
        $em->flush();

        // Recalculate sales order totals
        $salesOrder1->recalculateTotals();
        $em->flush();

        $this->seedActivityTypes($em, $company);
    }

    /**
     * Types d'activité de départ.
     *
     * Le type est obligatoire sur une activité, et la table était vide : la
     * liste déroulante du formulaire n'aurait proposé aucun choix, donc aucune
     * activité n'aurait pu être créée sur une installation neuve. Même défaut que
     * les campagnes, qui exigeaient un modèle d'email qu'on ne pouvait pas créer.
     */
    public function seedActivityTypes(EntityManagerInterface $em, Company $company): void
    {
        $labels = [
            'Appel téléphonique' => 'Échange téléphonique avec un contact.',
            'Réunion' => 'Rendez-vous physique ou visioconférence.',
            'Relance' => 'Reprise de contact après une proposition.',
            'Tâche' => 'Action interne à mener.',
            'Email' => 'Message écrit envoyé ou reçu.',
        ];

        $repository = $em->getRepository(ActivityType::class);

        foreach ($labels as $name => $description) {
            // Le nom est unique par société : on ne recrée pas ce qui existe.
            if ($repository->findOneBy(['name' => $name, 'company' => $company])) {
                continue;
            }

            $type = new ActivityType();
            $type->setName($name);
            $type->setDescription($description);
            $type->setCompany($company);

            $em->persist($type);
        }

        $em->flush();
    }
}
