<?php

namespace App\Tests\Unit\Module\Mail;

use App\Module\Mail\Service\MailValidator;
use PHPUnit\Framework\TestCase;

class MailValidatorTest extends TestCase
{
    public function testValidDomains(): void
    {
        $this->assertTrue(MailValidator::validDomain('example.com'));
        $this->assertTrue(MailValidator::validDomain('mail.example.com'));
        $this->assertTrue(MailValidator::validDomain('sub.mail.example.co.uk'));
    }

    public function testInvalidDomains(): void
    {
        $this->assertFalse(MailValidator::validDomain(''));
        $this->assertFalse(MailValidator::validDomain('-invalid.com'));
        $this->assertFalse(MailValidator::validDomain('invalid..com'));
        $this->assertFalse(MailValidator::validDomain('invalid site.com'));
        $this->assertFalse(MailValidator::validDomain('example'));
    }

    public function testValidLocalParts(): void
    {
        $this->assertTrue(MailValidator::validLocalPart('info'));
        $this->assertTrue(MailValidator::validLocalPart('first.last'));
        $this->assertTrue(MailValidator::validLocalPart('user+tag'));
        $this->assertTrue(MailValidator::validLocalPart('user_name-1'));
    }

    public function testInvalidLocalParts(): void
    {
        $this->assertFalse(MailValidator::validLocalPart(''));
        $this->assertFalse(MailValidator::validLocalPart('.starts-with-dot'));
        $this->assertFalse(MailValidator::validLocalPart('ends.with.dot.'));
        $this->assertFalse(MailValidator::validLocalPart('has space'));
        $this->assertFalse(MailValidator::validLocalPart('has@at'));
    }

    public function testValidEmails(): void
    {
        $this->assertTrue(MailValidator::validEmail('info@example.com'));
        $this->assertTrue(MailValidator::validEmail('first.last+tag@mail.example.co.uk'));
    }

    public function testInvalidEmails(): void
    {
        $this->assertFalse(MailValidator::validEmail('no-at-sign'));
        $this->assertFalse(MailValidator::validEmail('user@nodot'));
        $this->assertFalse(MailValidator::validEmail('@example.com'));
        $this->assertFalse(MailValidator::validEmail('user@'));
        $this->assertFalse(MailValidator::validEmail("user@example.org\n"));
        $this->assertFalse(MailValidator::validLocalPart("user\n"));
        $this->assertFalse(MailValidator::validDomain("example.org\n"));
        $domain = str_repeat(str_repeat('d', 62).'.', 3).'org';
        $this->assertTrue(MailValidator::validEmail(str_repeat('a', 61).'@'.$domain));
        $this->assertFalse(MailValidator::validEmail(str_repeat('a', 62).'@'.$domain));
    }
}
