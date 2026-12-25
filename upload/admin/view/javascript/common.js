function getURLVar(key) {
    var value = [];

    var query = String(document.location).split('?');

    if (query[1]) {
        var part = query[1].split('&');

        for (i = 0; i < part.length; i++) {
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

// The words of the text editor. English is in the folder of the editor. Another language comes with its language pack, which has
// the same folders: editor.path is the address, or empty when there are no words in editor.code, and then the editor is English.
function editorLanguage(editor) {
    var getUrl = CKEDITOR.getUrl;

    CKEDITOR.lang.languages = {'en': 1, 'en-au': 1, 'en-ca': 1, 'en-gb': 1};

    if (!editor.path) {
        return;
    }

    CKEDITOR.lang.languages[editor.code] = 1;

    CKEDITOR.getUrl = function(resource) {
        var file = resource.replace(CKEDITOR.basePath, '');

        return getUrl.call(CKEDITOR, new RegExp('(^|/)lang/' + editor.code + '\\.js$').test(file) ? editor.path + file : resource);
    };
}

// Give Bootstrap's focus trap a focusable dialog, including AJAX dialogs.
document.addEventListener('show.bs.modal', function(e) {
    if (!e.target.hasAttribute('tabindex')) {
        e.target.tabIndex = -1;
    }
});

// Bottom progress bar for page loads and admin requests.
(function() {
    var pending = 0;
    var shown = 0;
    var trickle = 0;
    var hideTimer = 0;
    var showTimer = 0;

    function bar() {
        var element = document.getElementById('fc-progress');

        if (element || !document.body) {
            return element;
        }

        element = document.createElement('div');
        element.id = 'fc-progress';
        element.hidden = true;
        element.setAttribute('role', 'progressbar');
        element.setAttribute('aria-valuemin', '0');
        element.setAttribute('aria-valuemax', '100');
        element.setAttribute('aria-valuenow', '0');
        element.setAttribute('aria-label', 'Loading');
        element.appendChild(document.createElement('span'));
        document.body.appendChild(element);

        return element;
    }

    function paint(value) {
        var element = bar();

        if (!element) {
            return;
        }

        shown = Math.max(0, Math.min(100, value));
        element.hidden = false;
        element.setAttribute('aria-valuenow', String(Math.round(shown)));
        element.firstElementChild.style.width = shown + '%';
    }

    function start() {
        pending++;

        if (pending > 1) {
            return;
        }

        clearTimeout(hideTimer);
        clearTimeout(showTimer);

        showTimer = setTimeout(function() {
            paint(12);
            trickle = setInterval(function() {
                if (shown < 86) {
                    paint(shown + Math.max(1, (90 - shown) * 0.08));
                }
            }, 240);
        }, 120);
    }

    function stop() {
        pending = Math.max(0, pending - 1);

        if (pending) {
            return;
        }

        clearTimeout(showTimer);
        clearInterval(trickle);

        if (!bar() || bar().hidden) {
            shown = 0;
            return;
        }

        paint(100);
        hideTimer = setTimeout(function() {
            var element = bar();

            if (element) {
                element.hidden = true;
                element.firstElementChild.style.width = '0';
                element.setAttribute('aria-valuenow', '0');
            }

            shown = 0;
        }, 180);
    }

    start();

    if (document.readyState === 'complete') {
        stop();
    } else {
        window.addEventListener('load', stop);
    }

    $(document).ajaxStart(start).ajaxStop(stop);

    if (window.fetch) {
        var nativeFetch = window.fetch;

        window.fetch = function() {
            start();

            return nativeFetch.apply(this, arguments).finally(stop);
        };
    }

    document.addEventListener('click', function(event) {
        var link = event.target.closest && event.target.closest('a[href]');

        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        if ((link.target && link.target !== '_self') || link.hasAttribute('download') || link.hasAttribute('data-bs-toggle') || link.hasAttribute('data-fc-toggle')) {
            return;
        }

        var href = link.getAttribute('href');

        if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) {
            return;
        }

        setTimeout(function() {
            if (!event.defaultPrevented) {
                start();
            }
        }, 0);
    });

    document.addEventListener('submit', function(event) {
        var form = event.target;

        if (event.defaultPrevented || (form && form.getAttribute('data-fc-toggle') === 'ajax')) {
            return;
        }

        start();
    });
})();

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

    $(document).on('click', '[data-bs-toggle=\'pagination\'] a', function(e) {
        e.preventDefault();

        var element = this;

        //[data-bs-target='pagination']

        $(this.target).load(this.href);
    });

    // Alert Fade
    $('#alert').observe(function() {
        window.setTimeout(function() {
            $('#alert .alert-dismissible').fadeTo(3000, 0, function() {
                $(this).remove();
            });
        }, 3000);
    });

    // Button
    +function($) {
        $.fn.button = function(state) {
            return this.each(function() {
                var element = this;

                if (state == 'loading') {
                    this.html = $(element).html();
                    this.state = $(element).prop('disabled');

                    $(element).prop('disabled', true).width($(element).width()).html('<i class="fa-solid fa-circle-notch fa-spin"></i>');
                }

                if (state == 'reset') {
                    $(element).prop('disabled', this.state).width('').html(this.html);
                }
            });
        }
    }(jQuery);
});

// Turns &amp; and friends back into text. A textarea never creates elements, so no markup in the value can run.
function decodeHTMLEntities(html) {
    var d = document.createElement('textarea');

    d.innerHTML = html;

    return d.value;
}

// Makes text safe to put into HTML. Use it for every value that goes into .html() or a string of markup.
function escapeHtml(text) {
    return String(text === undefined || text === null ? '' : text).replace(/[&<>"']/g, function(c) {
        return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
}

// Observe
+function($) {
    $.fn.observe = function(callback) {
        observer = new MutationObserver(callback);

        observer.observe($(this)[0], {
            characterData: false,
            childList: true,
            attributes: false
        });
    };
}(jQuery);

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

            jqxhr.done(function() {
                chain.execute();
            });
        } else {
            this.start = false;
        }
    }
}

var chain = new Chain();

// Forms
$(document).on('submit', 'form', function(e) {
    var element = this;
    var button = (e.originalEvent !== undefined && e.originalEvent.submitter !== undefined) ? e.originalEvent.submitter : '';

    if ($(element).attr('data-fc-toggle') == 'ajax' || $(button).attr('data-fc-toggle') == 'ajax') {
        e.preventDefault();

        var form = e.target;
        var action = $(button).attr('formaction') || $(form).attr('action');
        var method = $(button).attr('formmethod') || $(form).attr('method') || 'post';
        var enctype = $(button).attr('formenctype') || $(form).attr('enctype') || 'application/x-www-form-urlencoded';

        console.log(e);
        console.log(element);
        console.log('action ' + action);
        console.log('button ' + button);
        console.log('method ' + method);
        console.log('enctype ' + enctype);
        console.log($(element).serialize());

        // https://github.com/fcommerce/fcommerce/issues/9690
        if (typeof CKEDITOR != 'undefined') {
            for (instance in CKEDITOR.instances) {
                CKEDITOR.instances[instance].updateElement();
            }
        }

        $.ajax({
            url: action.replaceAll('&amp;', '&'),
            type: method,
            data: $(form).serialize(),
            dataType: 'json',
            contentType: enctype,
            beforeSend: function() {
                $(button).button('loading');
            },
            complete: function() {
                $(button).button('reset');
            },
            success: function(json, textStatus) {
                console.log(json);
                console.log(textStatus);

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

                    for (key in json['error']) {
                        $('#input-' + key.replaceAll('_', '-')).addClass('is-invalid').find('.form-control, .form-select, .form-check-input, .form-check-label').addClass('is-invalid');
                        $('#error-' + key.replaceAll('_', '-')).html(json['error'][key]).addClass('d-block');
                    }

                    // When no error is in sight, open the tab of the first one
                    var hidden = $(form).find('.invalid-feedback.d-block');

                    if (hidden.length && !hidden.filter(':visible').length) {
                        hidden.first().parents('.tab-pane:not(.active)').each(function() {
                            $('a[href="#' + this.id + '"], [data-bs-target="#' + this.id + '"]').first().tab('show');
                        });
                    }
                }

                if (json['success']) {
                    $('#alert').prepend('<div class="alert alert-success alert-dismissible"><i class="fa-solid fa-circle-check"></i> ' + json['success'] + ' <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>');

                    // Refresh
                    var url = $(form).attr('data-fc-load');
                    var target = $(form).attr('data-fc-target');

                    if (url !== undefined && target !== undefined) {
                        $(target).load(url);
                    }
                }

                // Replace any form values that correspond to form names.
                for (key in json) {
                    $(element).find('[name=\'' + key + '\']').val(json[key]);
                }
            },
            error: function(xhr, ajaxOptions, thrownError) {
                console.log(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
            }
        });
    }
});

// Upload
$(document).on('click', '[data-fc-toggle=\'upload\']', function() {
    var element = this;

    if (!$(element).prop('disabled')) {
        $('#form-upload').remove();

        $('body').prepend('<form enctype="multipart/form-data" id="form-upload" style="display: none;"><input type="file" name="file" value=""/></form>');

        $('#form-upload input[name=\'file\']').trigger('click');

        $('#form-upload input[name=\'file\']').on('change', function(e) {
            if ((this.files[0].size / 1024) > $(element).attr('data-fc-size-max')) {
                alert($(element).attr('data-fc-size-error'));

                $(this).val('');
            }
        });

        if (typeof timer != 'undefined') {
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
                        console.log(json);

                        if (json['error']) {
                            alert(json['error']);
                        }

                        if (json['success']) {
                            alert(json['success']);
                        }

                        if (json['code']) {
                            $($(element).attr('data-fc-target')).val(json['code']);

                            $(element).parent().find('[data-fc-toggle=\'download\'], [data-fc-toggle=\'clear\']').prop('disabled', false);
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

$(document).on('click', '[data-fc-toggle=\'download\']', function(e) {
    var element = this;

    var value = $($(element).attr('data-fc-target')).val();

    if (value != '') {
        location = 'index.php?route=tool/upload.download&user_token=' + getURLVar('user_token') + '&code=' + value;
    }
});

$(document).on('click', '[data-fc-toggle=\'clear\']', function() {
    var element = this;

    // Images
    var thumb = $(this).attr('data-fc-thumb');

    if (thumb !== undefined) {
        $(thumb).attr('src', $(thumb).attr('data-fc-placeholder'));
    }

    // Custom fields
    var download = $(element).parent().find('[data-fc-toggle=\'download\']');

    if (download.length) {
        $(element).parent().find('[data-fc-toggle=\'download\'], [data-fc-toggle=\'clear\']').prop('disabled', true);
    }

    $($(this).attr('data-fc-target')).val('');
});

// Image Manager
$(document).on('click', '[data-fc-toggle=\'image\']', function(e) {
    var element = this;

    $('#modal-image').remove();

    $.ajax({
        url: 'index.php?route=common/filemanager&user_token=' + getURLVar('user_token') + '&target=' + encodeURIComponent($(element).attr('data-fc-target')) + '&thumb=' + encodeURIComponent($(element).attr('data-fc-thumb')),
        dataType: 'html',
        beforeSend: function() {
            $(element).button('loading');
        },
        complete: function() {
            $(element).button('reset');
        },
        success: function(html) {
            $('body').append(html);

            $('#modal-image').modal('show');
        }
    });
});

// Autocomplete
+function($) {
    $.fn.autocomplete = function(option) {
        return this.each(function() {
            var element = this;
            var $dropdown = $('#' + $(element).attr('data-fc-target'));

            if (!$dropdown.length) {
                return;
            }

            this.timer = null;
            this.items = [];

            $.extend(this, option);

            var requestId = 0;
            var menu = $dropdown[0];

            // Bootstrap's dropdown keyboard handler requires a toggle button.
            $dropdown.removeClass('dropdown-menu').addClass('autocomplete-menu');
            element.setAttribute('aria-controls', menu.id);

            function close() {
                requestId++;
                clearTimeout(element.timer);
                $dropdown.removeClass('show');
                window.removeEventListener('resize', position);
                document.removeEventListener('scroll', position, true);
            }

            // The input can be in a group, a scrolling table or a modal.
            // Keep the list in its form but position it against the viewport.
            function position() {
                var rect = element.getBoundingClientRect();
                var top = element.closest('.modal') ? 0 : document.getElementById('header').getBoundingClientRect().bottom;
                var width = document.documentElement.clientWidth;
                var height = document.documentElement.clientHeight;

                if (!rect.width || rect.bottom <= top || rect.top >= height || rect.left >= width || rect.right <= 0) {
                    close();
                    return;
                }

                menu.style.width = rect.width + 'px';
                var left = document.dir == 'rtl' ? rect.right - menu.offsetWidth : rect.left;
                var above = rect.top - top - 8;
                var below = height - rect.bottom - 8;
                var flip = below < menu.scrollHeight + 2 && above > below;

                menu.style.maxHeight = Math.max(0, flip ? above : below) + 'px';
                menu.style.left = Math.max(4, Math.min(left, width - menu.offsetWidth - 4)) + 'px';
                menu.style.top = (flip ? rect.top - menu.offsetHeight - 4 : rect.bottom + 4) + 'px';
            }

            $(element).on('focusin input', function(e) {
                if (e.type == 'input' || !menu.contains(e.relatedTarget)) {
                    element.request();
                }
            }).on('click', function() {
                if (!$dropdown.hasClass('show')) {
                    element.request();
                }
            });

            $(element).add($dropdown).on('focusout', function(e) {
                if (e.relatedTarget !== element && !menu.contains(e.relatedTarget)) {
                    close();
                }
            }).on('keydown', function(e) {
                if (!$dropdown.hasClass('show')) {
                    if (e.key == 'ArrowDown') {
                        element.request();
                    }

                    return;
                }

                if (e.key == 'Escape') {
                    e.preventDefault();
                    e.stopPropagation();
                    element.focus();
                    close();
                } else if (e.key == 'ArrowDown' || e.key == 'ArrowUp') {
                    e.preventDefault();

                    var items = $dropdown.find('a');
                    var index = items.index(e.target);

                    if (e.key == 'ArrowDown') {
                        items.eq(Math.min(index + 1, items.length - 1)).trigger('focus');
                    } else if (index > 0) {
                        items.eq(index - 1).trigger('focus');
                    } else {
                        element.focus();
                    }
                }
            });

            // Click
            $dropdown.on('click', 'a', function(e) {
                e.preventDefault();

                var value = $(this).attr('href');

                if (element.items[value] !== undefined) {
                    element.focus();
                    element.select(element.items[value]);

                    close();
                }
            });

            // Request
            this.request = function() {
                clearTimeout(this.timer);

                var id = ++requestId;

                $dropdown.html('<li><span class="dropdown-item disabled"><i class="fa-solid fa-circle-notch fa-spin"></i></span></li>').addClass('show');
                window.addEventListener('resize', position);
                document.addEventListener('scroll', position, true);
                position();

                this.timer = setTimeout(function() {
                    element.source(element.value, function(json) {
                        if (id == requestId) {
                            element.response(json);
                        }
                    });
                }, 150);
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
                    position();
                } else {
                    close();
                }
            }
        });
    }
}(jQuery);

$(document).ready(function() {
    // Header
    $('#nav-notification [data-fc-toggle=\'notification\']').on('click', function(e) {
        e.preventDefault();

        var element = this;

        $('#modal-notification').remove();

        $.ajax({
            url: $(element).attr('href'),
            dataType: 'html',
            success: function(html) {
                $('body').append(html);

                $('#modal-notification').modal('show');
            }
        });
    });

    // Match the current route even after following a direct link or opening
    // an edit form. Expanding a section does not change the current page.
    var route = new URLSearchParams(location.search).get('route') || 'common/dashboard';

    var themePage = /^extension\/[^/]+\/theme\//.test(route);

    if (route == 'setting/setting') {
        route = 'setting/store';
    } else if (themePage) {
        route = 'design/theme_installer';
    } else if (route.startsWith('extension/')) {
        route = 'plugin/extension';
    }

    var current = $('#menu a[href]:not(.parent)').filter(function() {
        var path = new URL(this.href).searchParams.get('route');

        return path && (route == path || route.startsWith(path + '.'));
    }).first();

    current.attr('aria-current', 'page');
    current.parents('li').addClass('active').children('a.parent').removeClass('collapsed').attr('aria-expanded', 'true');
    current.parents('ul.collapse').addClass('show');

    if (current.length) {
        current[0].scrollIntoView({block: 'nearest'});
    }

    // Menu
    function toggleMenu(open) {
        $('#column-left').toggleClass('active', open);
        $('#button-menu').attr('aria-expanded', open);

        if (open) {
            requestAnimationFrame(function() {
                (current.length ? current : $('#menu a').first()).trigger('focus');
            });
        } else {
            $('#button-menu').trigger('focus');
        }
    }

    $('#button-menu').on('click', function() {
        toggleMenu(!$('#column-left').hasClass('active'));
    });

    $('#backdrop').on('click', function() {
        toggleMenu(false);
    });

    $(document).on('keydown', function(e) {
        if (e.key == 'Escape' && $('#column-left.active').length && $('#button-menu').is(':visible')) {
            toggleMenu(false);
        }
    });

    // Light or dark
    $('#button-theme').on('click', function() {
        var dark = document.documentElement.getAttribute('data-bs-theme') != 'dark';

        if (dark) {
            document.documentElement.setAttribute('data-bs-theme', 'dark');
        } else {
            document.documentElement.removeAttribute('data-bs-theme');
        }

        localStorage.setItem('fc_theme', dark ? 'dark' : 'light');

        $(document).trigger('theme');
    });

    $('#nav-language .dropdown-item').on('click', function(e) {
        e.preventDefault();

        var element = this;

        $.ajax({
            url: 'index.php?route=common/language.save&user_token=' + getURLVar('user_token'),
            type: 'post',
            data: 'code=' + $(element).attr('href') + '&redirect=' + encodeURIComponent($('#input-redirect').val()),
            dataType: 'json',
            success: function(json) {
                console.log($(element).attr('href'));
                console.log($('input-redirect').val());

                if (json['redirect']) {
                    location = json['redirect'];
                }

                if (json['error']) {
                    $('#alert').prepend('<div class="alert alert-danger alert-dismissible"><i class="fa-solid fa-circle-exclamation"></i> ' + json['error'] + ' <button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>');
                }
            },
            error: function(xhr, ajaxOptions, thrownError) {
                console.log(thrownError + "\r\n" + xhr.statusText + "\r\n" + xhr.responseText);
            }
        });
    });
});
