function getURLVar(key) {
    var value = [];

    var query = String(document.location).split('?');

    if (query[1]) {
        var part = query[1].split('&');

        for (var i = 0; i < part.length; i++) {
            var data = part[i].split('=');

            if (data[0] && data[1]) {
                value[data[0]] = data[1];
            }
        }

        if (value[key]) {
            return value[key];
        } else {
            return '';
        }
    }
}

// Observe
+function($) {
    $.fn.observe = function(callback) {
        var observer = new MutationObserver(callback);

        observer.observe($(this)[0], {
            characterData: false,
            childList: true,
            attributes: false
        });
    };
}(jQuery);

$(document).ready(function() {
    // Handle AJAX controls too. Pointer clicks can restore focus after a
    // confirmation dialog, so only open on keyboard focus or actual hover.
    var tooltipSelector = '[data-bs-toggle="tooltip"]';

    $(document).on('mouseenter focusin', tooltipSelector, function(e) {
        if (e.type == 'mouseenter' || this.matches(':focus-visible')) {
            bootstrap.Tooltip.getOrCreateInstance(this, {trigger: 'manual', animation: false, offset: [0, 8]}).show();
        }
    }).on('mouseleave focusout', tooltipSelector, function() {
        bootstrap.Tooltip.getInstance(this)?.hide();
    });

    $(document).on('keydown', function(e) {
        if (e.key == 'Escape') {
            $(tooltipSelector + '[aria-describedby]').each(function() {
                bootstrap.Tooltip.getInstance(this)?.hide();
            });
        }
    });

    // A row's inline click handler can remove its button before bubbling.
    document.addEventListener('click', function(e) {
        var trigger = e.target.closest(tooltipSelector);

        if (trigger) {
            bootstrap.Tooltip.getInstance(trigger)?.hide();
        }
    }, true);

    // Good news goes away by itself, unless somebody is at it. An error stays until it is closed or the next answer comes.
    $('#alert').observe(function() {
        window.setTimeout(function() {
            $('#alert .alert-dismissible:not(.alert-danger):not(:hover):not(:focus-within)').fadeTo(3000, 0, function() {
                $(this).remove();
            });
        }, 5000);
    });
});

// Button
$(document).ready(function() {
    +function($) {
        $.fn.button = function(state) {
            return this.each(function() {
                var element = this;

                if (state == 'loading') {
                    this.html = $(element).html();
                    this.state = $(element).prop('disabled');
                    this.focused = document.activeElement == element;

                    $(element).prop('disabled', true).width($(element).width()).html('<i class="fa-solid fa-circle-notch fa-spin text-light"></i>');
                }

                if (state == 'reset') {
                    $(element).prop('disabled', this.state).width('').html(this.html);

                    // A button loses the focus while it is disabled: back to it, or on to the first field that is wrong
                    if (this.focused && (!document.activeElement || document.activeElement == document.body)) {
                        var wrong = $(element).closest('form').find('input.is-invalid, select.is-invalid, textarea.is-invalid').filter(':visible')[0];

                        (wrong || element).focus();
                    }

                    this.focused = false;
                }
            });
        };
    }(jQuery);
});

// Accessibility: names and errors that a screen reader can find, also in what comes later and in templates of older themes
function access() {
    var close = $('#alert').attr('aria-live', 'polite').attr('data-fc-close') || 'Close';

    $('.btn-close:not([aria-label])').attr('aria-label', close);

    $('.invalid-feedback[id^="error-"]').each(function() {
        var field = document.getElementById('input-' + this.id.substring(6));

        if (!field) {
            return;
        }

        var wrong = $(this).hasClass('d-block');

        // The box around radio buttons and check boxes has the name of the option, and nobody can go to it
        var fields = $(field).is('input, select, textarea') ? $(field) : $(field).find('input, select, textarea');

        (fields.length ? fields : $(field)).each((i, input) => {
            var ids = (input.getAttribute('aria-describedby') || '').split(' ').filter(id => id && id != this.id);

            if (wrong) {
                ids.push(this.id);
                input.setAttribute('aria-invalid', 'true');
            } else if (input.hasAttribute('aria-invalid')) {
                input.removeAttribute('aria-invalid');
            } else {
                return;
            }

            if (ids.length) {
                input.setAttribute('aria-describedby', ids.join(' '));
            } else {
                input.removeAttribute('aria-describedby');
            }
        });
    });
}

$(document).ready(access).on('ajaxComplete', access);

$(document).on('click', '.skip-link', function() {
    $('#content').attr('tabindex', '-1').trigger('focus');
});

// Forms
$(document).on('submit', 'form', function (e) {
    var element = this;
    var button = (e.originalEvent !== undefined && e.originalEvent.submitter !== undefined) ? e.originalEvent.submitter : '';

    if ($(element).attr('data-fc-toggle') == 'ajax' || $(button).attr('data-fc-toggle') == 'ajax') {
        e.preventDefault();

        var form = e.target;
        var action = $(button).attr('formaction') || $(form).attr('action');
        var method = $(button).attr('formmethod') || $(form).attr('method') || 'post';
        var enctype = $(button).attr('formenctype') || $(form).attr('enctype') || 'application/x-www-form-urlencoded';

        // https://github.com/fcommerce/fcommerce/issues/9690
        if (typeof CKEDITOR != 'undefined') {
            for (var instance in CKEDITOR.instances) {
                CKEDITOR.instances[instance].updateElement();
            }
        }

        $.ajax({
            url: action.replaceAll('&amp;', '&'),
            type: method,
            data: $(form).serialize(),
            dataType: 'json',
            contentType: enctype,
            beforeSend: function () {
                $(button).button('loading');
            },
            complete: function () {
                $(button).button('reset');
            },
            success: function (json, textStatus) {
                $('.alert-dismissible').remove();
                $(element).find('.is-invalid').removeClass('is-invalid');
                $(element).find('.invalid-feedback').removeClass('d-block');

                if (json['redirect']) {
                    location = json['redirect'];
                }

                if (typeof json['error'] == 'string') {
                    $('#alert').prepend('<div class="alert alert-danger alert-dismissible"><i class="fa-solid fa-circle-exclamation"></i> ' + json['error'] + ' <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>');
                }

                if (typeof json['error'] == 'object') {
                    if (json['error']['warning']) {
                        $('#alert').prepend('<div class="alert alert-danger alert-dismissible"><i class="fa-solid fa-circle-exclamation"></i> ' + json['error']['warning'] + ' <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>');
                    }

                    for (var key in json['error']) {
                        $('#input-' + key.replaceAll('_', '-')).addClass('is-invalid').find('.form-control, .form-select, .form-check-input, .form-check-label').addClass('is-invalid');
                        $('#error-' + key.replaceAll('_', '-')).html(json['error'][key]).addClass('d-block');
                    }
                }

                if (json['success']) {
                    if (!fc.added(json, $(form).is('[data-fc-quiet]'))) {
                        $('#alert').prepend('<div class="alert alert-success alert-dismissible"><i class="fa-solid fa-circle-check"></i> ' + json['success'] + ' <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>');
                    }

                    // Refresh
                    var url = $(form).attr('data-fc-load');
                    var target = $(form).attr('data-fc-target');

                    if (url !== undefined && target !== undefined) {
                        $(target).load(url);
                    }
                }

                // Replace any form values that correspond to form names.
                for (var key in json) {
                    $(element).find('[name=\'' + key + '\']').val(json[key]);
                }
            },
            error: function (xhr, ajaxOptions, thrownError) {
                console.log(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
            }
        });
    }
});

// Upload
$(document).on('click', 'button[data-fc-toggle=\'upload\']', function() {
    var element = this;

    if (!$(element).prop('disabled')) {
        $('#form-upload').remove();

        $('body').prepend('<form enctype="multipart/form-data" id="form-upload" style="display: none;"><input type="file" name="file" value=""/></form>');

        $('#form-upload input[name=\'file\']').trigger('click');

        $('#form-upload input[name=\'file\']').on('change', function(e) {
            if ((this.files[0].size / 1024) > parseInt($(element).attr('data-fc-size-max'), 10)) {
                alert($(element).attr('data-fc-size-error'));

                $(this).val('');
            }
        });

        if (typeof timer !== 'undefined') {
            clearInterval(timer);
        }

        var timer = setInterval(function() {
            if ($('#form-upload input[name=\'file\']').val() != '') {
                clearInterval(timer);

                $.ajax({
                    url: $(element).attr('data-fc-url'),
                    type: 'post',
                    data: new FormData($('#form-upload')[0]),
                    dataType: 'json',
                    cache: false,
                    contentType: false,
                    processData: false,
                    beforeSend: function() {
                        $(element).button('loading');
                    },
                    complete: function() {
                        $(element).button('reset');
                    },
                    success: function(json) {
                        if (json['error']) {
                            alert(json['error']);
                        }

                        if (json['success']) {
                            alert(json['success']);
                        }

                        if (json['code']) {
                            $($(element).attr('data-fc-target')).attr('value', json['code']);
                        }
                    },
                    error: function(xhr, ajaxOptions, thrownError) {
                        console.log(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
                    }
                });
            }
        }, 500);
    }
});

// Chain ajax calls.
class Chain {
    constructor() {
        this.start = false;
        this.data = [];
    }

    attach(call) {
        this.data.push(call);

        if (!this.start) {
            this.execute();
        }
    }

    execute() {
        if (this.data.length) {
            this.start = true;

            var call = this.data.shift();

            var jqxhr = call();

            // Go on after a failed request too, or every later call would wait for ever
            jqxhr.always(function() {
                chain.execute();
            });
        } else {
            this.start = false;
        }
    }
}

var chain = new Chain();

// Reload part of a page in turn with the other checkout requests. The shop writes the whole session at the end of a
// request, so two requests at the same time can undo each other's changes, such as the shipping options just found.
chain.load = function(selector, url) {
    chain.attach(function() {
        return $.get(url).done(function(html) {
            $(selector).html(html);
        });
    });
};

// Autocomplete
+function($) {
    $.fn.autocomplete = function(option) {
        return this.each(function() {
            var element = this;
            var $dropdown = $('#' + $(element).attr('data-fc-target'));

            this.timer = null;
            this.items = [];

            $.extend(this, option);

            // Focus in
            $(element).on('focusin', function() {
                element.request();
            });

            // Focus out
            $(element).on('focusout', function(e) {
                if (!e.relatedTarget || !$(e.relatedTarget).hasClass('dropdown-item')) {
                    this.timer = setTimeout(function(object) {
                        object.removeClass('show');
                    }, 150, $dropdown);
                }
            });

            // Input
            $(element).on('input', function(e) {
                element.request();
            });

            // Click
            $dropdown.on('click', 'a', function(e) {
                e.preventDefault();

                var value = $(this).attr('href');

                if (element.items[value] !== undefined) {
                    element.select(element.items[value]);

                    $dropdown.removeClass('show');
                }
            });

            // Request
            this.request = function() {
                clearTimeout(this.timer);

                $('#autocomplete-loading').remove();
                $dropdown.find('li').remove();

                $dropdown.prepend('<li id="autocomplete-loading"><span class="dropdown-item text-center disabled"><i class="fa-solid fa-circle-notch fa-spin"></i></span></li>');
                $dropdown.addClass('show');

                this.timer = setTimeout(function(object) {
                    object.source($(object).val(), $.proxy(object.response, object));
                }, 150, this);
            }

            // Response
            this.response = function(json) {
                var html = '';
                var category = {};
                var name;
                var i = 0, j = 0;

                if (json.length) {
                    for (i = 0; i < json.length; i++) {
                        // update element items
                        this.items[json[i]['value']] = json[i];

                        if (!json[i]['category']) {
                            // ungrouped items
                            html += '<li><a href="' + json[i]['value'] + '" class="dropdown-item">' + json[i]['label'] + '</a></li>';
                        } else {
                            // grouped items
                            name = json[i]['category'];

                            if (!category[name]) {
                                category[name] = [];
                            }

                            category[name].push(json[i]);
                        }
                    }

                    for (name in category) {
                        html += '<li><h6 class="dropdown-header">' + name + '</h6></li>';

                        for (j = 0; j < category[name].length; j++) {
                            html += '<li><a href="' + category[name][j]['value'] + '" class="dropdown-item">' + category[name][j]['label'] + '</a></li>';
                        }
                    }

                    $dropdown.html(html);
                } else {
                    $dropdown.removeClass('show');
                }
            }
        });
    }
}(jQuery);

$(document).ready(function() {
    // Currency
    $('#form-currency .dropdown-item').on('click', function(e) {
        e.preventDefault();

        $('#form-currency input[name=\'code\']').val($(this).data('code'));

        $('#form-currency').submit();
    });

    // Language
    $('#form-language .dropdown-item').on('click', function(e) {
        e.preventDefault();

        $('#form-language input[name=\'code\']').val($(this).data('code'));

        $('#form-language').submit();
    });

    // Product List
    $(document).on('click', '#button-list', function() {
        var element = this;

        $('#product-list').attr('class', 'row row-cols-1 product-list');

        $('#button-grid').removeClass('active');
        $('#button-list').addClass('active');

        localStorage.setItem('display', 'list');
    });

    // Product Grid
    $(document).on('click', '#button-grid', function() {
        var element = this;

        // What a shame bootstrap does not take into account dynamically loaded columns
        $('#product-list').attr('class', 'row row-cols-1 row-cols-sm-2 row-cols-md-2 row-cols-lg-3');

        $('#button-list').removeClass('active');
        $('#button-grid').addClass('active');

        localStorage.setItem('display', 'grid');
    });

    // Local Storage
    if (localStorage.getItem('display') == 'list') {
        $('#product-list').attr('class', 'row row-cols-1 product-list');
        $('#button-list').addClass('active');
    } else {
        $('#product-list').attr('class', 'row row-cols-1 row-cols-sm-2 row-cols-md-2 row-cols-lg-3');
        $('#button-grid').addClass('active');
    }

    /* Agree to Terms */
    $('body').on('click', '.modal-link', function(e) {
        e.preventDefault();

        var element = this;

        $('#modal-information').remove();

        $.ajax({
            url: $(element).attr('href'),
            dataType: 'html',
            success: function(html) {
                $('body').append(html);

                $('#modal-information').modal('show');
            }
        });
    });

    // Cookie Policy: "Cookie settings" shows the notice again, to change the answer
    $(document).on('click', '[data-fc-cookie]', function(e) {
        e.preventDefault();

        var element = this;

        $.ajax({
            url: $(element).attr('href'),
            dataType: 'html',
            success: function(html) {
                $('#cookie').remove();
                $(html).appendTo('body').find('summary, button').first().trigger('focus');
            }
        });
    });

    $(document).on('click', '#cookie button', function() {
        var element = this;
        var url = $(this).val();

        // Somebody who chooses says yes or no to each kind
        if ($(this).is('[data-fc-choice]')) {
            $('#cookie input[data-fc-kind]').each(function() {
                url += '&' + $(this).attr('data-fc-kind') + '=' + (this.checked ? 1 : 0);
            });
        }

        $.ajax({
            url: url,
            type: 'get',
            dataType: 'json',
            beforeSend: function() {
                $(element).button('loading');
            },
            complete: function() {
                $(element).button('reset');
            },
            success: function(json) {
                if (json['success']) {
                    // Analytics and other code that waited for the answer
                    $('template[data-fc-consent]').each(function() {
                        var kind = $(this).attr('data-fc-consent');

                        if (kind && json['kinds'] ? json['kinds'][kind] : json['agree']) {
                            // jQuery runs the scripts in it
                            $(this).before($.parseHTML(this.innerHTML, document, true));
                        }

                        $(this).remove();
                    });

                    $(document).trigger('fc:consent', [!!json['agree'], json['kinds'] || {}]);

                    // The answer changed: a new page has the right code
                    if (json['reload']) {
                        location.reload();

                        return;
                    }

                    $('#cookie').fadeOut(400, function() {
                        $('#cookie').remove();
                    });
                }
            },
            error: function(xhr, ajaxOptions, thrownError) {
                console.log(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
            }
        });
    });
});

// Makes text safe to put into HTML. Use it for every value that goes into .html() or a string of markup.
function escapeHtml(text) {
    return String(text === undefined || text === null ? '' : text).replace(/[&<>"']/g, function(c) {
        return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
}


/*
 * Storefront: the slide-out cart, the pop-up after "Add to cart", search while typing, and product lists that change
 * without loading the page again. Set in Design > Storefront. The templates carry the settings in data-fc-* attributes, so
 * a theme can use or leave out any part.
 *
 * Events on document, for themes and extensions:
 *   fc:consent (event, agree, kinds)  the visitor answered the cookie notice: agree is a yes to all, kinds has
 *                              statistics and marketing one by one
 *   fc:added  (event, added)   a product went into the cart: product_id, name, model, brand, quantity, price, currency
 *   fc:cart   (event)          the cart changed
 *   fc:list   (event, element) a product list was filled again
 */
var fc = {};

/*
 * What visitors do, for analytics extensions: view_item, search, view_cart, add_to_cart, remove_from_cart, add_to_wishlist,
 * begin_checkout, add_shipping_info, add_payment_info, purchase, sign_up, contact. See system/library/tracking.php.
 *
 *   fc.onTrack(function(event) { event.event, event.id, event.value, event.currency, event.items ... });
 *
 * The function also gets the events that happened before it was there, such as those before the visitor accepted cookies.
 */
fc.events = [];
fc.trackers = [];

fc.track = function(event) {
    fc.events.push(event);

    $.each(fc.trackers, function(index, tracker) {
        try {
            tracker(event);
        } catch (e) {
            console.log(e);
        }
    });
};

fc.onTrack = function(tracker) {
    fc.trackers.push(tracker);

    $.each(fc.events.slice(), function(index, event) {
        try {
            tracker(event);
        } catch (e) {
            console.log(e);
        }
    });
};

$(document).ready(function() {
    var element = document.getElementById('fc-events');

    if (element) {
        $.each(JSON.parse(element.textContent), function(index, event) {
            fc.track(event);
        });
    }
});

// Answers of the shop can carry events too
$(document).on('ajaxSuccess', function(e, xhr, settings, json) {
    if (json && typeof json == 'object' && $.isArray(json['track'])) {
        $.each(json['track'], function(index, event) {
            fc.track(event);
        });
    }
});

$(document).ready(function() {
    var body = document.body;

    // Dialogs: the browser's own <dialog> keeps the focus inside and closes with Escape
    fc.dialog = function(id, type) {
        var dialog = document.getElementById(id);

        if (!dialog) {
            dialog = document.createElement('dialog');
            dialog.id = id;
            dialog.className = type;
            body.appendChild(dialog);

            // The checkout still shows the cart as it was
            dialog.addEventListener('close', function() {
                if (fc.stale) {
                    location.reload();
                }
            });

            // A click beside the dialog closes it
            dialog.addEventListener('click', function(e) {
                if (e.target === dialog || $(e.target).closest('[data-fc-close]').length) {
                    dialog.close();
                }
            });
        }

        return dialog;
    };

    fc.show = function(dialog) {
        if (!dialog.open) {
            dialog.showModal();
        }
    };

    // Cart
    var cart = function() {
        return document.querySelector('[data-fc-cart]');
    };

    fc.cart = function() {
        var button = cart();

        if (!button) {
            return;
        }

        var drawer = fc.dialog('cart-drawer', 'fc-drawer');

        if (!drawer.innerHTML) {
            drawer.innerHTML = '<div class="fc-drawer-body fc-drawer-empty"><i class="fa-solid fa-circle-notch fa-spin"></i></div>';
        }

        fc.show(drawer);

        return fc.loadCart();
    };

    fc.loadCart = function() {
        var drawer = document.getElementById('cart-drawer');

        if (!drawer || !drawer.open || !cart()) {
            return $.Deferred().resolve();
        }

        return $.get(cart().getAttribute('data-fc-cart')).done(function(html) {
            var top = $(drawer).find('.fc-drawer-body').scrollTop();

            $(drawer).html(html).find('.fc-drawer-body').scrollTop(top);
        });
    };

    // After any change: the button in the header, the open panel, and the cart page
    fc.refreshCart = function() {
        $.get('index.php?route=common/cart.info&language=' + fc.language()).done(function(html) {
            $('#cart').html(html);

            fc.loadCart();
        });

        if ($('#shopping-cart').length) {
            $('#shopping-cart').load('index.php?route=checkout/cart.list&language=' + fc.language());
        } else if ($('#checkout-checkout').length) {
            fc.stale = true;
        }

        $(document).trigger('fc:cart');
    };

    fc.language = function() {
        var button = cart();
        var match = button ? /[?&]language=([\w-]+)/.exec(button.getAttribute('data-fc-cart')) : null;

        return match ? match[1] : document.documentElement.lang;
    };

    $(document).on('click', '[data-fc-cart]', function(e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey || !window.HTMLDialogElement) {
            return;
        }

        e.preventDefault();

        fc.cart();
    });

    // The price of one kilogram, litre or piece follows the chosen size and quantity
    var unit = {timer: 0, count: 0};

    $(document).on('change input', '#form-product', function() {
        var form = this;
        var target = $('[data-fc-unit-price]');
        var url = target.attr('data-fc-unit-price') || '';

        if (!url) {
            return;
        }

        // An answer to an earlier choice is old
        var count = ++unit.count;

        clearTimeout(unit.timer);

        unit.timer = setTimeout(function() {
            $.post(url, $(form).serialize(), null, 'json').done(function(json) {
                if (count != unit.count || !json || typeof json['text'] != 'string') {
                    return;
                }

                target.html(json['text']);

                if (json['contents']) {
                    $('[data-fc-contents]').html(json['contents']);
                }

                // A page can show the price in two places
                $('[data-fc-unit-discount]').closest('ul').each(function() {
                    $(this).find('[data-fc-unit-discount]').each(function(i) {
                        $(this).children().html((json['discounts'] || [])[i] || '');
                    });
                });
            }).fail(function() {
                // No price is better than the one of another size
                if (count == unit.count) {
                    target.empty();
                }
            });
        }, 250);
    });

    // Called with the answer of checkout/cart.add. Returns true when it shows the result itself.
    fc.added = function(json, quiet) {
        if (!json['added']) {
            return false;
        }

        $(document).trigger('fc:added', [json['added']]);

        if (quiet) {
            // A suggestion inside the panel or the pop-up
            var open = document.getElementById('cart-popup');

            if (open && open.open) {
                $.get(fc.popup).done(function(html) {
                    $(open).html(html);
                });
            }

            fc.loadCart();

            return true;
        }

        if (json['added']['action'] == 'drawer' && cart()) {
            fc.cart();

            return true;
        }

        if (json['added']['action'] == 'popup') {
            var popup = fc.dialog('cart-popup', 'fc-dialog');

            fc.popup = json['added']['popup'].replace(/&amp;/g, '&');

            $.get(fc.popup).done(function(html) {
                if (html) {
                    $(popup).html(html);

                    fc.show(popup);
                }
            });

            return true;
        }

        return false;
    };

    var change = function(url, data, element) {
        $(element).closest('li').addClass('is-loading');

        $.post(url.replace(/&amp;/g, '&'), data, null, 'json').always(function() {
            fc.refreshCart();
        });
    };

    var quantity = function(stepper, value) {
        var key = stepper.attr('data-fc-cart-key');

        if (value < 1) {
            change(stepper.attr('data-fc-cart-remove'), {key: key}, stepper);
        } else {
            change(stepper.attr('data-fc-cart-edit'), {key: key, quantity: value}, stepper);
        }
    };

    $(document).on('click', '[data-fc-cart-key] [data-fc-step]', function() {
        var stepper = $(this).closest('[data-fc-cart-key]');

        quantity(stepper, (parseInt(stepper.find('input').val(), 10) || 0) + parseInt($(this).attr('data-fc-step'), 10));
    });

    $(document).on('change', '[data-fc-cart-key] input', function() {
        quantity($(this).closest('[data-fc-cart-key]'), parseInt(this.value, 10) || 0);
    });

    $(document).on('click', '[data-fc-cart-delete]', function() {
        change($(this).attr('data-fc-url'), {key: $(this).attr('data-fc-cart-delete')}, this);
    });

    // Search while typing
    $('[data-fc-suggest]').each(function() {
        var form = $(this);
        var input = form.find('input[name=\'search\']');
        var box = $('<div class="fc-suggest" hidden></div>').appendTo(form);
        var minimum = parseInt(form.attr('data-fc-minimum'), 10) || 2;
        var timer, request, last = '';

        var close = function() {
            box.prop('hidden', true);
        };

        input.on('input focus', function() {
            var value = $.trim(this.value);

            clearTimeout(timer);

            if (value.length < minimum) {
                last = '';

                close();

                return;
            }

            if (value === last) {
                box.prop('hidden', !box.html());

                return;
            }

            timer = setTimeout(function() {
                if (request) {
                    request.abort();
                }

                form.addClass('is-loading');

                request = $.get(form.attr('data-fc-suggest').replace(/&amp;/g, '&'), {search: value}).done(function(html) {
                    last = value;

                    box.html(html).prop('hidden', !html);
                }).always(function() {
                    form.removeClass('is-loading');
                });
            }, 200);
        });

        // The arrow keys go through the results
        form.on('keydown', function(e) {
            if (e.key == 'Escape') {
                close();

                return;
            }

            if ((e.key != 'ArrowDown' && e.key != 'ArrowUp') || box.prop('hidden')) {
                return;
            }

            e.preventDefault();

            var items = [input[0]].concat(box.find('a').get());
            var index = items.indexOf(document.activeElement) + (e.key == 'ArrowDown' ? 1 : -1);

            items[(index + items.length) % items.length].focus();
        });

        $(document).on('click', function(e) {
            if (!form[0].contains(e.target)) {
                close();
            }
        });

        form.on('focusout', function(e) {
            if (e.relatedTarget && !form[0].contains(e.relatedTarget)) {
                close();
            }
        });
    });

    // Product lists
    var results = function() {
        return document.getElementById('product-results');
    };

    var display = function() {
        var list = localStorage.getItem('display') == 'list';

        $('#product-list').attr('class', list ? 'row row-cols-1 product-list' : 'row row-cols-1 row-cols-sm-2 row-cols-md-2 row-cols-lg-3');

        $('#button-list').toggleClass('active', list);
        $('#button-grid').toggleClass('active', !list);
    };

    var ready = function() {
        var filter = document.querySelector('.fc-filter');

        $('[data-fc-filter-open]').prop('hidden', !filter);

        // "Load more" by itself when the visitor comes near it
        var more = document.querySelector('[data-fc-more="scroll"] [data-fc-more-next]');

        if (more && window.IntersectionObserver) {
            new IntersectionObserver(function(entries, observer) {
                if (entries[0].isIntersecting) {
                    observer.disconnect();
                    more.click();
                }
            }, {rootMargin: '600px'}).observe(more);
        }
    };

    var loading = null;

    var fetchPage = function(url) {
        if (loading) {
            loading.abort();
        }

        loading = $.ajax({url: url, dataType: 'html'});

        return loading.then(function(html) {
            return new DOMParser().parseFromString(html, 'text/html');
        });
    };

    // Show another list in the same page: other filters, order or page
    fc.go = function(url, back) {
        url = url.replace(/&amp;/g, '&');

        if (!results() || results().getAttribute('data-fc-list') != '1') {
            location = url;

            return;
        }

        $(results()).addClass('is-loading');
        $('.fc-filter').addClass('is-loading');

        fetchPage(url).done(function(page) {
            var next = page.getElementById('product-results');

            if (!next) {
                location = url;

                return;
            }

            results().replaceWith(next);

            // Keep the filters the visitor is using open and in place
            $('.fc-filter').each(function(i) {
                var other = page.querySelectorAll('.fc-filter')[i];

                if (other) {
                    var top = $(this).find('.fc-filter-list').map(function() { return this.scrollTop; }).get();

                    $(this).html(other.innerHTML).removeClass('is-loading').find('.fc-filter-list').each(function(j) { this.scrollTop = top[j] || 0; });
                } else {
                    $(this).removeClass('is-loading');
                }
            });

            document.title = page.title;

            if (!back) {
                history.pushState({fc: true}, '', url);
            }

            if (next.getBoundingClientRect().top < 0) {
                next.scrollIntoView({block: 'start'});
            }

            display();
            ready();

            $(document).trigger('fc:list', [next]);
        }).fail(function(xhr, status) {
            if (status != 'abort') {
                location = url;
            }
        });
    };

    $(document).on('change', 'select[data-fc-go]', function() {
        fc.go(this.value);
    });

    $(document).on('click', 'a[data-fc-go], #product-results .pagination a', function(e) {
        if (!e.ctrlKey && !e.metaKey && !e.shiftKey) {
            e.preventDefault();

            fc.go(this.href);
        }
    });

    window.addEventListener('popstate', function() {
        if (results()) {
            fc.go(location.href, true);
        }
    });

    $(document).on('click', '[data-fc-more-next]', function(e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey) {
            return;
        }

        e.preventDefault();

        var button = this;
        var url = button.href;

        $(button).addClass('disabled').attr('aria-busy', 'true');

        fetchPage(url).done(function(page) {
            var items = page.getElementById('product-list');

            if (!items) {
                location = url;

                return;
            }

            var first = items.firstElementChild;

            // The products above are still there: no link to them, unless the page started further on
            var foot = $(page).find('#product-results .list-foot');
            var previous = $('#product-results [data-fc-more-previous]');

            foot.find('[data-fc-more-previous]').remove();
            foot.find('.list-more').prepend(previous);

            $('#product-list').append($(items).children());
            $('#product-results .list-foot').replaceWith(foot);
            // Coming back from a product starts at the last loaded page
            history.replaceState({fc: true}, '', url);

            ready();

            $(document).trigger('fc:list', [first]);
        }).fail(function(xhr, status) {
            if (status != 'abort') {
                location = url;
            }
        });
    });

    // Filters
    $(document).on('change submit', '.fc-filter', function(e) {
        e.preventDefault();

        var form = $(this);
        var url = form.attr('action');
        var query = [];

        form.find('input[type=\'hidden\']').each(function() {
            query.push(encodeURIComponent(this.name) + '=' + encodeURIComponent(this.value));
        });

        ['filter', 'brand'].forEach(function(name) {
            var values = form.find('[name=\'' + name + '[]\']:checked').map(function() { return this.value; }).get();

            if (values.length) {
                query.push(name + '=' + values.join(','));
            }
        });

        ['stock', 'sale'].forEach(function(name) {
            if (form.find('[name=\'' + name + '\']').is(':checked')) {
                query.push(name + '=1');
            }
        });

        var from = parseFloat(form.find('[data-fc-price=\'from\']').val());
        var to = parseFloat(form.find('[data-fc-price=\'to\']').val());

        if (from > 0 || to > 0) {
            if (from > 0 && to > 0 && from > to) {
                [from, to] = [to, from];
            }

            query.push('price=' + (from > 0 ? +from.toFixed(2) : '') + '-' + (to > 0 ? +to.toFixed(2) : ''));
        }

        fc.go(url + (query.length ? '?' + query.join('&') : ''));
    });

    // On a small screen the filters open as a panel
    $(document).on('click', '[data-fc-filter-open]', function() {
        var filter = $('.fc-filter').first();
        var panel = fc.dialog('filter-drawer', 'fc-drawer fc-drawer-start');
        var place = $('<span hidden></span>').insertBefore(filter);

        $(panel).html('<header><h2></h2><button type="button" class="btn-close" data-fc-close></button></header><div class="fc-drawer-body"></div>');
        $(panel).find('h2').text($.trim($(this).text()));
        $(panel).find('.fc-drawer-body').append(filter);

        $(panel).one('close', function() {
            place.replaceWith(filter);
        });

        fc.show(panel);
    });

    ready();
});
