<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202115400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE contributor (id INT AUTO_INCREMENT NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, biography LONGTEXT DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE copy (id INT AUTO_INCREMENT NOT NULL, inventorycode VARCHAR(50) NOT NULL, status VARCHAR(30) NOT NULL, acquisition_date DATE DEFAULT NULL, physical_condition VARCHAR(30) NOT NULL, edition_id INT NOT NULL, library_site_id INT NOT NULL, INDEX IDX_4DBABB8274281A5E (edition_id), INDEX IDX_4DBABB828C7CAE76 (library_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id INT AUTO_INCREMENT NOT NULL, isbn VARCHAR(20) DEFAULT NULL, publisher VARCHAR(150) DEFAULT NULL, publication_year INT DEFAULT NULL, language VARCHAR(10) NOT NULL, format VARCHAR(50) NOT NULL, cover_url VARCHAR(500) DEFAULT NULL, work_id INT NOT NULL, INDEX IDX_A891181FBB3453DB (work_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition_contributor (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(30) NOT NULL, edition_id INT NOT NULL, contributor_id INT NOT NULL, INDEX IDX_9F7EB14D74281A5E (edition_id), INDEX IDX_9F7EB14D7A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE fine (id INT AUTO_INCREMENT NOT NULL, amount NUMERIC(8, 2) NOT NULL, reason VARCHAR(50) NOT NULL, status VARCHAR(30) NOT NULL, issued_at DATETIME NOT NULL, paid_at DATETIME DEFAULT NULL, loan_id INT NOT NULL, UNIQUE INDEX UNIQ_BEA95492CE73868F (loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE inter_site_transfer (id INT AUTO_INCREMENT NOT NULL, requested_at DATETIME NOT NULL, shipped_at DATETIME DEFAULT NULL, received_at DATETIME DEFAULT NULL, status VARCHAR(30) NOT NULL, copy_id INT NOT NULL, source_site_id INT NOT NULL, destination_site_id INT NOT NULL, INDEX IDX_59CDE3B4A8752772 (copy_id), INDEX IDX_59CDE3B4BF62AE2E (source_site_id), INDEX IDX_59CDE3B49884293E (destination_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE library_site (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(20) NOT NULL, name VARCHAR(150) NOT NULL, address VARCHAR(255) NOT NULL, city VARCHAR(100) NOT NULL, is_active TINYINT NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan (id INT AUTO_INCREMENT NOT NULL, loan_date DATETIME NOT NULL, due_date DATETIME NOT NULL, return_date DATETIME DEFAULT NULL, status VARCHAR(30) NOT NULL, renewal_count INT NOT NULL, member_id INT NOT NULL, copy_id INT NOT NULL, INDEX IDX_C5D30D037597D3FE (member_id), INDEX IDX_C5D30D03A8752772 (copy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE member (id INT AUTO_INCREMENT NOT NULL, member_number VARCHAR(30) NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, phone VARCHAR(30) DEFAULT NULL, address VARCHAR(255) DEFAULT NULL, registration_date DATE NOT NULL, is_active TINYINT NOT NULL, user_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_70E4FA78A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, status VARCHAR(30) NOT NULL, notified_at DATETIME DEFAULT NULL, expires_at DATETIME DEFAULT NULL, member_id INT NOT NULL, edition_id INT NOT NULL, pickup_site_id INT NOT NULL, INDEX IDX_42C849557597D3FE (member_id), INDEX IDX_42C8495574281A5E (edition_id), INDEX IDX_42C84955999F10EB (pickup_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subscription (id INT AUTO_INCREMENT NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, status VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, member_id INT NOT NULL, plan_id INT NOT NULL, INDEX IDX_A3C664D37597D3FE (member_id), INDEX IDX_A3C664D3E899029B (plan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subscription_plan (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, description LONGTEXT DEFAULT NULL, max_loans INT NOT NULL, loan_duration_days INT NOT NULL, max_renewals INT NOT NULL, daily_fine_amount NUMERIC(8, 2) NOT NULL, is_active TINYINT DEFAULT 1 NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_IDENTIFIER_EMAIL (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, subtitle VARCHAR(255) DEFAULT NULL, description LONGTEXT DEFAULT NULL, original_publication_year INT DEFAULT NULL, document_type VARCHAR(50) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work_contributor (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(30) NOT NULL, work_id INT NOT NULL, contributor_id INT NOT NULL, INDEX IDX_C5AE7750BB3453DB (work_id), INDEX IDX_C5AE77507A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB8274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB828C7CAE76 FOREIGN KEY (library_site_id) REFERENCES library_site (id)');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES work (id)');
        $this->addSql('ALTER TABLE edition_contributor ADD CONSTRAINT FK_9F7EB14D74281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)');
        $this->addSql('ALTER TABLE edition_contributor ADD CONSTRAINT FK_9F7EB14D7A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id)');
        $this->addSql('ALTER TABLE fine ADD CONSTRAINT FK_BEA95492CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id)');
        $this->addSql('ALTER TABLE inter_site_transfer ADD CONSTRAINT FK_59CDE3B4A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id)');
        $this->addSql('ALTER TABLE inter_site_transfer ADD CONSTRAINT FK_59CDE3B4BF62AE2E FOREIGN KEY (source_site_id) REFERENCES library_site (id)');
        $this->addSql('ALTER TABLE inter_site_transfer ADD CONSTRAINT FK_59CDE3B49884293E FOREIGN KEY (destination_site_id) REFERENCES library_site (id)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D037597D3FE FOREIGN KEY (member_id) REFERENCES member (id)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id)');
        $this->addSql('ALTER TABLE member ADD CONSTRAINT FK_70E4FA78A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849557597D3FE FOREIGN KEY (member_id) REFERENCES member (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955999F10EB FOREIGN KEY (pickup_site_id) REFERENCES library_site (id)');
        $this->addSql('ALTER TABLE subscription ADD CONSTRAINT FK_A3C664D37597D3FE FOREIGN KEY (member_id) REFERENCES member (id)');
        $this->addSql('ALTER TABLE subscription ADD CONSTRAINT FK_A3C664D3E899029B FOREIGN KEY (plan_id) REFERENCES subscription_plan (id)');
        $this->addSql('ALTER TABLE work_contributor ADD CONSTRAINT FK_C5AE7750BB3453DB FOREIGN KEY (work_id) REFERENCES work (id)');
        $this->addSql('ALTER TABLE work_contributor ADD CONSTRAINT FK_C5AE77507A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB8274281A5E');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB828C7CAE76');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181FBB3453DB');
        $this->addSql('ALTER TABLE edition_contributor DROP FOREIGN KEY FK_9F7EB14D74281A5E');
        $this->addSql('ALTER TABLE edition_contributor DROP FOREIGN KEY FK_9F7EB14D7A19A357');
        $this->addSql('ALTER TABLE fine DROP FOREIGN KEY FK_BEA95492CE73868F');
        $this->addSql('ALTER TABLE inter_site_transfer DROP FOREIGN KEY FK_59CDE3B4A8752772');
        $this->addSql('ALTER TABLE inter_site_transfer DROP FOREIGN KEY FK_59CDE3B4BF62AE2E');
        $this->addSql('ALTER TABLE inter_site_transfer DROP FOREIGN KEY FK_59CDE3B49884293E');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D037597D3FE');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03A8752772');
        $this->addSql('ALTER TABLE member DROP FOREIGN KEY FK_70E4FA78A76ED395');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849557597D3FE');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495574281A5E');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955999F10EB');
        $this->addSql('ALTER TABLE subscription DROP FOREIGN KEY FK_A3C664D37597D3FE');
        $this->addSql('ALTER TABLE subscription DROP FOREIGN KEY FK_A3C664D3E899029B');
        $this->addSql('ALTER TABLE work_contributor DROP FOREIGN KEY FK_C5AE7750BB3453DB');
        $this->addSql('ALTER TABLE work_contributor DROP FOREIGN KEY FK_C5AE77507A19A357');
        $this->addSql('DROP TABLE contributor');
        $this->addSql('DROP TABLE copy');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE edition_contributor');
        $this->addSql('DROP TABLE fine');
        $this->addSql('DROP TABLE inter_site_transfer');
        $this->addSql('DROP TABLE library_site');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE member');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE subscription');
        $this->addSql('DROP TABLE subscription_plan');
        $this->addSql('DROP TABLE user');
        $this->addSql('DROP TABLE work');
        $this->addSql('DROP TABLE work_contributor');
    }
}
