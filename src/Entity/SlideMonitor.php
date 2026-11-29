<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sulu Schaufenster Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SuluSchaufenster\Entity;

/**
 * A slide runs on a monitor, at a place in the order of that monitor.
 */
class SlideMonitor
{
    // Set by Doctrine through reflection, never in code
    // @phpstan-ignore property.unusedType
    private ?int $id = null;

    public function __construct(private Slide $slide, private Monitor $monitor, private int $position = 0)
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSlide(): Slide
    {
        return $this->slide;
    }

    public function getMonitor(): Monitor
    {
        return $this->monitor;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }
}
