(function ($, Drupal, once) {
    Drupal.behaviors.AskUsPopup = {
        attach: function (context, settings) {
            // Pop-up chat window
            $(once('askus-popup', 'a.askus-popup', context)).click(function(event) {
                var url = $(this).attr("href");
                var windowName = "Ask Us Chat";
                var windowAttributes = "height=560,width=400,menubar=no," +
                    "resizable=yes,scrollbars=yes,status=yes,toolbar=no";
                window.open(url, windowName, windowAttributes);
                event.preventDefault();
                event.stopPropagation();
                return false;
            });

            // The title's Ask Us link points to the help page; when chat is
            // available, switch it to the chat pop-up. Done here rather than
            // server-side so guide pages can be cached.
            $(once('askus-title', 'a.askus-title-link[data-askus-chat]', context)).each(function() {
                var $link = $(this);
                $.ajax({
                    crossDomain: true,
                    dataType: 'xml',
                    type: 'GET',
                    url: 'https://ca.libraryh3lp.com/presence/jid/askus/chat.ca.libraryh3lp.com/xml',
                    success: function(data) {
                        if ($(data).find('resource:first').attr('show') === 'available') {
                            $link.attr('href', $link.data('askus-chat')).addClass('askus-popup');
                            Drupal.attachBehaviors($link.parent()[0], settings);
                        }
                    }
                });
            });

            $(once('guide-tabs', '#guide', context)).each(function() {
                // Push tab hash to history when it is shown
                $('#guide .Accordion-panel').on('show-guide-tab', function() {
                    var thisHash = '#' + this.id;
                    if (location.hash != thisHash) {
                        history.pushState({}, "", thisHash);
                    }

                    // GA4 drops URL fragments, so report the tab as a query param
                    if (typeof gtag === 'function') {
                        gtag('event', 'page_view', {
                            page_location: location.origin + location.pathname + '?tab=' + this.id,
                            page_title: document.title + ' - ' + $('#btn-' + this.id).text().trim()
                        });
                    }
                });

                // Show tab if hash exists, first tab otherwise.
                window.addEventListener('popstate', function(e) {
                    if (!location.hash) {
                        $('#guide nav .navbar-nav button').attr({'aria-expanded': 'false', 'aria-disabled': 'false'});
                        $('#guide nav .navbar-nav button:first').attr({'aria-expanded': 'true', 'aria-disabled': 'true'}).focus();
                        $('#guide .Accordion-panel').attr('hidden', 'hidden');
                        $('#guide .Accordion-panel:first').removeAttr('hidden');
                    }
                    else {
                        showTab(location.hash);
                    }
                });

                // Fire event when guide nav button is clicked
                $('#guide nav .navbar-nav button').on('click', function() {
                    $('#' + $(this).attr('aria-controls')).trigger('show-guide-tab');
                });

                // Direct Links to tabs
                if (location.hash) {
                    showTab(location.hash);
                }
            });

            // Navigate to tabs and deep linked achors
            function showTab(id) {
                id = id.replace('#', '');
                var tabParts = id.split('__');
                $('#guide nav .navbar-nav button[aria-controls="' + tabParts[0] + '"]').click();
                document.querySelector('#' + id).scrollIntoView({
                    behavior: 'smooth'
                });
            }
        }
    };
})(jQuery, Drupal, once);
