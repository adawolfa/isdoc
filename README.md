# ISDOC

This is a PHP library for parsing and generating [ISDOC](http://www.isdoc.cz/) files.

Supports:

- ISDOC 6.0.2
- ISDOCX (read/write)
- PDF with embedded XML (read/write, requires [smalot/pdfparser](https://github.com/smalot/pdfparser))

## Installation

~~~bash
composer require adawolfa/isdoc
~~~

## Reading files

~~~php
$manager = Adawolfa\ISDOC\Manager::create();
$invoice = $manager->reader->file('filename.isdoc');

print $invoice->id;

foreach ($invoice->invoiceLines as $invoiceLine) {
    print $invoiceLine->note->content;
}
~~~

By default, files are deserialized into `Adawolfa\ISDOC\Schema\Invoice`. All code in that namespace is automatically generated from the official XSD schema. You can extend the base `Invoice` class and map your or your vendor's extensions.

~~~php
use Adawolfa\ISDOC\Map;

class MyInvoice extends Adawolfa\ISDOC\Schema\Invoice
{
    #[Map('Extensions')]
    private ?MyExtensions $extensions;
}

class MyExtensions
{
    #[Map('CustomElement')]
    private string $customElement;
}

$invoice = $manager->reader->file('filename.isdoc', MyInvoice::class);
~~~

## Writing files

You should use the decorated `Adawolfa\ISDOC\Invoice` class when creating ISDOC files, as the constructor is more sane and with reasonable defaults. It also takes care of some of the summary fields.

~~~php
$invoice = new ISDOC\Invoice(
    '12345',
    '00000000-0000-0000-0000-000000001234',
    DateTimeImmutable::createFromFormat('Y-m-d', '2021-08-16'),
    false,
    'CZK',
    new ISDOC\Schema\Invoice\AccountingSupplierParty(
        new ISDOC\Schema\Invoice\Party(
            new ISDOC\Schema\Invoice\PartyIdentification('12345678'),
            new ISDOC\Schema\Invoice\PartyName('Firma, a. s.'),
            new ISDOC\Schema\Invoice\PostalAddress(
                'Dlouhá',
                '1234',
                'Praha',
                '100 01',
                new ISDOC\Schema\Invoice\Country('CZ', 'Česká republika')
            )
        )
    )
);

$invoice->invoiceLines->add(
    new ISDOC\Schema\Invoice\InvoiceLine('1', '100.0', '121.0', '21.0', '100.0', '121.0',
        new ISDOC\Schema\Invoice\ClassifiedTaxCategory(
            '21',
            ISDOC\Schema\Invoice\ClassifiedTaxCategory::VAT_CALCULATION_METHOD_FROM_THE_TOP,
        ),
    )
);

$manager->writer->file($invoice, 'filename.isdoc');
~~~

## ISDOCX

ISDOCX files are supported. Either use the `.isdocx` extension or specify the file format when reading/writing.

~~~php
$invoice = $manager->reader->file('filename.isdocx', ISDOC\Schema\Invoice::class, $manager::FORMAT_ISDOCX);
$manager->writer->file('filename.isdocx', $manager::FORMAT_ISDOCX);
~~~

Attachments (a.k.a. supplements) are supported out of box. When generating an ISDOCX file, use `Adawolfa\ISDOC\Invoice\Supplement`:

~~~php
$supplement = Adawolfa\ISDOC\Invoice\Supplement::fromPath('attachment.pdf');
$invoice->supplementsList->add($supplement);
~~~

Digest will be computed and appended automatically (SHA1, no other algorithms are supported as of now).

When reading, a different subclass is being used:

~~~php
foreach ($invoice->supplementsList as $supplement) {

    if ($supplement instanceof Adawolfa\ISDOC\Invoice\RemoteSupplement) {
        
        if (!$supplement->ok) {
            throw new Exception('Digest failed.');
        }
        
        $supplement->saveTo("supplements/{$supplement->filename}");
        
    }

}
~~~

Reading supplement contents requires the `mbstring` extension, because their names are matched case-insensitively. It is optional otherwise; without it, accessing an ISDOCX supplement throws a `SupplementException`.

## PDF

PDF files with embedded ISDOC are supported. Either use the `.pdf` extension or specify the file format when reading/writing.

~~~php
$invoice = $manager->reader->file('filename.pdf', ISDOC\Schema\Invoice::class, $manager::FORMAT_PDF);
$manager->writer->file('filename.pdf', $manager::FORMAT_PDF);
~~~

The PDF itself is added as a supplement automatically when reading. When writing, you need to add the PDF to the supplement list first:

~~~php
$supplements = new SupplementList();
$supplements->add(Adawolfa\ISDOC\Invoice\Supplement::fromPath('invoice.pdf'));
$invoice->supplementsList = $supplements;
$manager->writer->file($invoice, 'filename.pdf');
~~~

The ISDOC will be appended as an embedded file in the resulting PDF, together with any other supplements.

## FAQ

#### I have a non-conforming ISDOC file that's missing a required value.

You might encounter an exception like this:

~~~
Fatal error: Uncaught Adawolfa\ISDOC\Data\ValueException: Value VATApplicable is missing.
~~~

By default, the decoder hydrates (that is, decodes and assigns) all declared properties unless they are not present in the ISDOC file and have a default value. Some values are always supposed to be there, but sometimes they simply aren't because of an incomplete implementation on the issuing side.

One way to get around this is to enable the relaxed hydration mode, which causes the hydrator simply skip such properties.

~~~php
$manager = Adawolfa\ISDOC\Manager::create($skipMissingPrimitiveValuesHydration = true);
$invoice = $manager->reader->file('filename.isdoc');
~~~

Do note, however, that such an object might have uninitialized properties, causing issues later on.

#### I have an international ISDOC file with multiple party tax schemes.

Due to previous implementation mistake, the library only supports a single `PartyTaxScheme` per `Party`, manifesting in the following error:

~~~
Value Party/PartyTaxScheme/CompanyID is missing.
~~~

Currently, the only workaround is to specify the tax scheme you're interested in ahead of time. Individual tax schemes are identified using the `TaxScheme` element, usually containing `VAT` for Czech invoices and `TIN` for Slovak ones.

~~~php
// Reading Slovakian identifier.
$manager = Adawolfa\ISDOC\Manager::create(false, $preferredTaxScheme = 'TIN');
$invoice = $manager->reader->file('filename.isdoc');
$invoice->getAccountingSupplierParty()->getParty()->getPartyTaxScheme()?->getCompanyID();
~~~

By default, the first tax scheme is being used.