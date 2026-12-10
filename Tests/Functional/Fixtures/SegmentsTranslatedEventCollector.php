<?php

declare(strict_types=1);

/*
 * This file is part of TYPO3 CMS-based extension "wr_deepl_translate" by werkraum.
 *
 *  It is free software; you can redistribute it and/or modify it under
 *  the terms of the GNU General Public License, either version 2
 *  of the License, or any later version.
 *
 */

namespace Werkraum\DeeplTranslate\Tests\Functional\Fixtures;

use Werkraum\DeeplTranslate\Translation\Event\SegmentsTranslatedEvent;

/**
 * Records the dispatched events. Registered as listener by the fixture extension
 * segments_event_collector; static, because every frontend request boots its own container.
 */
final class SegmentsTranslatedEventCollector
{
    /**
     * @var list<SegmentsTranslatedEvent>
     */
    public static array $events = [];

    public function __invoke(SegmentsTranslatedEvent $event): void
    {
        self::$events[] = $event;
    }
}
