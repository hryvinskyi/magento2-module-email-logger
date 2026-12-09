<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailLogger\Model\Source;

use Hryvinskyi\EmailLogger\Api\Data\EmailStatus;
use Hryvinskyi\EmailLogger\Api\EmailStatusLabelsInterface;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;

/**
 * Every status of a logged mail, by its stored value, in the words the status labels give
 */
class EmailStatusOptions implements OptionSourceInterface
{
    /**
     * @param EmailStatusLabelsInterface $labels
     */
    public function __construct(
        private readonly EmailStatusLabelsInterface $labels
    ) {
    }

    /**
     * @inheritDoc
     *
     * @return list<array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        return array_map(
            fn (EmailStatus $status): array => ['value' => $status->value, 'label' => $this->labels->label($status)],
            EmailStatus::cases()
        );
    }
}
