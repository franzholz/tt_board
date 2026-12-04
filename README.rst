
|TYPO3| |Monthly Downloads| |Latest Stable Version|

=========================
TYPO3 extension tt_board
=========================

:Repository:  https://github.com/franzholz/tt_board
:Read online: https://docs.typo3.org/p/jambagecom/tt-board/main/en-us/Index.html
:TER:         https://extensions.typo3.org/extension/tt_board/


The extension tt_board brings a forum in list or tree view to TYPO3 13.4 LTS and TYPO3 14.3 LTS.

Requirements
------------

* TYPO3 13.4.15 - 14.3.99 (PHP 8.2 - 8.5)
* `jambagecom/div2007 <https://typo3.org>`__ (>= 2.4.10)
* `jambagecom/tslib-fetce <https://typo3.org>`__ (>= 0.12.0, provides the legacy ``FORM`` content object and ``FEData`` submit processing required in TYPO3 v14)


Configuration
-------------

Include the static TypoScript definitions via the Site Configuration (**Sites -> Setup -> Sets**) or your TypoScript template.

You must have set this in the constants:

::

   PAGE_TARGET = _top


The entry form is only available for logged in front end users of group id=1 by default.
You can activate this in the constants for all users and even those without a login:

::

   plugin.tt_board {
      memberOfGroups = 0
   }


Upgrade Requirement
-------------------

Since version 1.18.0 you must execute the Upgrade Wizard in the TYPO3 Install Tool / Maintenance module to convert legacy ``tt_board`` plugin content elements to the dedicated ``CType`` values ``ttboard_tree`` and ``ttboard_list``.


.. |TYPO3| image:: https://img.shields.io/badge/TYPO3-Extension-orange?logo=TYPO3
   :target: https://extensions.typo3.org/extension/tt_board
.. |Monthly Downloads| image:: https://poser.pugx.org/jambagecom/tt-board/d/monthly
   :target: https://packagist.org/packages/jambagecom/tt-board
.. |Latest Stable Version| image:: https://poser.pugx.org/jambagecom/tt-board/v
   :target: https://packagist.org/packages/jambagecom/tt-board

