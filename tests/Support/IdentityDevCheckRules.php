<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

use Studeo\Check\Engine\RuleSet;
use Studeo\Check\Profiles\Cap1Rules;

final class IdentityDevCheckRules
{
    public function rules(): RuleSet
    {
        return Cap1Rules::make()->rules();
    }
}
