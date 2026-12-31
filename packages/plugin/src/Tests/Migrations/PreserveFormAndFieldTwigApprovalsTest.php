<?php

namespace Solspace\Freeform\Tests\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Fields\Implementations\FileUploadField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Library\Templates\FormTwigScope;
use Solspace\Freeform\migrations\m261231_160000_PreserveExistingFormTwigScopes;
use Solspace\Freeform\migrations\m261231_170000_PreserveExistingFieldTwigApprovals;
use Solspace\Freeform\Tests\Helpers\UsesCraft6Container;

#[CoversClass(m261231_160000_PreserveExistingFormTwigScopes::class)]
#[CoversClass(m261231_170000_PreserveExistingFieldTwigApprovals::class)]
final class PreserveFormAndFieldTwigApprovalsTest extends TestCase
{
    use UsesCraft6Container;

    #[TestWith([true])]
    #[TestWith([false])]
    public function testExistingV5ChoicesTakePrecedenceOverCompatibilityDefaults(bool $v5): void
    {
        Schema::create('freeform_forms', static function (Blueprint $table) use ($v5): void {
            $table->id();
            $table->text('metadata');
            if ($v5) {
                $table->integer('legacyTwigScopes');
            }
        });
        Schema::create('freeform_forms_fields', static function (Blueprint $table) use ($v5): void {
            $table->id();
            $table->string('type');
            $table->text('metadata');
            if ($v5) {
                $table->boolean('allowAdvancedUploadLocationTwig');
                $table->boolean('allowAdvancedPaymentTwig');
            }
        });

        $forms = DB::table('freeform_forms');
        $fields = DB::table('freeform_forms_fields');
        $scopes = FormTwigScope::ManualRecipients->value | FormTwigScope::FieldAttributes->value;
        $forms->insert(['metadata' => '{"general":{"name":"Existing"}}'] + ($v5 ? ['legacyTwigScopes' => $scopes] : []));
        $forms->insert(['metadata' => '{"general":{"name":"Off"}}'] + ($v5 ? ['legacyTwigScopes' => 0] : []));
        $fields->insert(['type' => StripeField::class, 'metadata' => '{"description":"{{ form.name }}"}']
            + ($v5 ? ['allowAdvancedUploadLocationTwig' => false, 'allowAdvancedPaymentTwig' => false] : []));
        $fields->insert(['type' => FileUploadField::class, 'metadata' => '{"defaultUploadLocation":"{{ form.handle }}"}']
            + ($v5 ? ['allowAdvancedUploadLocationTwig' => true, 'allowAdvancedPaymentTwig' => false] : []));

        self::assertTrue((new m261231_160000_PreserveExistingFormTwigScopes())->safeUp());
        self::assertTrue((new m261231_170000_PreserveExistingFieldTwigApprovals())->safeUp());
        self::assertSame($v5 ? [$scopes, 0] : [13, 13], $forms->orderBy('id')->pluck('metadata')->map(FormTwigScope::fromMetadata(...))->all());
        $metadata = $fields->orderBy('id')->pluck('metadata')->map(static fn ($value) => json_decode($value, true))->all();
        self::assertSame(!$v5, $metadata[0]['allowAdvancedPaymentTwig']);
        self::assertTrue($metadata[1]['allowAdvancedUploadLocationTwig']);
        self::assertSame('{{ form.name }}', $metadata[0]['description']);
        self::assertSame('{{ form.handle }}', $metadata[1]['defaultUploadLocation']);

        $forms->where('id', 1)->update(['metadata' => '{"legacyTwigScopes":0}']);
        self::assertTrue((new m261231_160000_PreserveExistingFormTwigScopes())->safeUp());
        self::assertSame(0, FormTwigScope::fromMetadata($forms->where('id', 1)->value('metadata')));
    }
}
