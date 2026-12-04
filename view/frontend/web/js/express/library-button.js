define(
    [],
    function () {
        'use strict';

        return {
            /**
             * Asks the library to (re)mount every express button on the page. Needed for
             * buttons injected after the boot scan (e.g. the mini-cart customer-data
             * section); a no-op until the library has loaded, whose own boot scan covers
             * the elements present at that point.
             *
             * `Sequra.onLoad` only defers while the loader shim is in place: the library drains
             * SequraOnLoad once on load and never revisits it, so a callback queued afterwards
             * would never run. Once the real library is there, call it directly.
             */
            refreshButtons: function () {
                var sequra = window.Sequra;

                if (!sequra) {
                    return;
                }

                if (typeof sequra.refreshComponents === 'function') {
                    sequra.refreshComponents({scope: '.sequra-express-checkout-button'});

                    return;
                }

                if (typeof sequra.onLoad === 'function') {
                    sequra.onLoad(function () {
                        window.Sequra.refreshComponents({scope: '.sequra-express-checkout-button'});
                    });
                }
            }
        };
    }
);
