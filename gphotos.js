/**
 * Embed a Google Photos share album as markup or images.
 *
 * Copyright (C) 2026 nyetwurk
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Listing still happens on the PHP host (index.php?format=json).
 * The browser cannot talk to Google Photos directly.
 */
var gphotos = {
    load: function (settings) {
	var container = document.getElementById(settings.containerId);
	if (!container) {
	    return;
	}
	if (!settings.url) {
	    container.textContent = 'Missing share url.';
	    return;
	}

	var params = new URLSearchParams();
	params.set('url', settings.url);
	params.set('format', 'json');
	params.set('size', settings.imageSize != null ? String(settings.imageSize) : '1024');

	fetch(gphotos._endpoint(settings) + '?' + params.toString())
	    .then(function (response) {
		return response.json().then(function (data) {
		    if (!response.ok || data.error) {
			throw new Error(data.error || ('HTTP ' + response.status));
		    }
		    return data;
		});
	    })
	    .then(function (data) {
		gphotos._render(container, data.photos || [], settings);
	    })
	    .catch(function (err) {
		container.textContent = err.message || String(err);
	    });
    },

    _endpoint: function (settings) {
	if (settings.endpoint) {
	    var endpoint = settings.endpoint;
	    if (endpoint.indexOf('.php') !== -1) {
		return endpoint;
	    }
	    return endpoint.replace(/\/?$/, '/');
	}
	var scripts = document.getElementsByTagName('script');
	for (var i = scripts.length - 1; i >= 0; i--) {
	    var src = scripts[i].src || '';
	    if (src.indexOf('gphotos.js') !== -1) {
		return src.replace(/gphotos\.js(\?.*)?$/, '');
	    }
	}
	return '';
    },

    _render: function (container, photos, settings) {
	container.textContent = '';
	var ubb = !!settings.ubb;
	var br = !!settings.br;
	var lf = !!settings.lf;
	var asImages = !!settings.images;

	for (var i = 0; i < photos.length; i++) {
	    var src = photos[i].url;
	    if (asImages) {
		var img = document.createElement('img');
		img.src = src;
		img.alt = '';
		container.appendChild(img);
		if (lf) {
		    container.appendChild(document.createElement('br'));
		}
		continue;
	    }

	    var line = ubb ? ('[img]' + src + '[/img]') : ('<img src="' + src + '">');
	    if (br) {
		line += '<br>';
	    }
	    container.appendChild(document.createTextNode(line));
	    if (lf) {
		container.appendChild(document.createElement('br'));
	    }
	}
    }
};
