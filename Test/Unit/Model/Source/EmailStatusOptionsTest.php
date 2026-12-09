<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Test\Unit\Model\Source;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Api\EmailStatusLabelsInterface;
use Hryvinskyi\EmailLogger\Model\Source\EmailStatusOptions;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;

/**
 * The status filter and column of the grid offer every status of a logged mail, by its stored value, in the words
 * the status labels give
 */
class EmailStatusOptionsTest extends TestCase
{
    public function testEveryStatusIsOfferedInTheWordsOfItsLabel(): void
    {
        $labels = new class implements EmailStatusLabelsInterface {
            public function label(EmailStatus $status): Phrase
            {
                return new Phrase('label of %1', [$status->value]);
            }
        };

        $options = array_map(
            static fn (array $option): array => ['value' => $option['value'], 'label' => (string) $option['label']],
            (new EmailStatusOptions($labels))->toOptionArray()
        );

        self::assertSame(
            [
                ['value' => 'sent', 'label' => 'label of sent'],
                ['value' => 'failed', 'label' => 'label of failed'],
                ['value' => 'not_sent', 'label' => 'label of not_sent'],
            ],
            $options
        );
    }
}
