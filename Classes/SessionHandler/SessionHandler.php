<?php

declare(strict_types=1);

namespace JambageCom\TtBoard\SessionHandler;

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use TYPO3\CMS\Core\SingletonInterface;

use JambageCom\Div2007\SessionHandler\Typo3SessionHandler;

/**
 * TYPO3 session handling utility.
 */
class SessionHandler extends Typo3SessionHandler implements SingletonInterface
{
}
