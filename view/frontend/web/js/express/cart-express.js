define(
    [
        'jquery',
        'Sequra_Core/js/express/library-button'
    ],
    function ($, libraryButton) {
        'use strict';

        // Render states returned by the availability endpoint (mirrors AvailabilityEvaluator).
        const STATE_BUTTON = 'button',
            STATE_MESSAGE = 'message';

        /**
         * Re-checks mini-cart availability against the non-cached endpoint and reconciles the
         * cached button with the live answer: still available → leave it; "not available for your
         * account" → replace it with the inline message; otherwise → remove it. A transport error
         * leaves the button untouched (fail open).
         *
         * @param {jQuery} $wrapper The mini-cart express wrapper element.
         * @param {String} url The availability endpoint URL.
         */
        function recheckMiniCartAvailability($wrapper, url) {
            $.ajax({
                url: url,
                dataType: 'json',
                cache: false
            }).done(function (data) {
                var state = data && data.state ? data.state : '';

                if (state === STATE_BUTTON) {
                    return;
                }

                if (state === STATE_MESSAGE) {
                    $wrapper.empty().append(
                        $('<span/>', {
                            'class': 'sequra-express-checkout-unavailable',
                            text: data.message || ''
                        })
                    );

                    return;
                }

                $wrapper.remove();
            });
        }

        return function (config, element) {
            const $wrapper = $(element),
                availabilityUrl = $wrapper.data('availabilityUrl');

            libraryButton.refreshButtons();

            if (availabilityUrl && $wrapper.hasClass('sequra-express-checkout--minicart')) {
                recheckMiniCartAvailability($wrapper, availabilityUrl);
            }
        };
    }
);
