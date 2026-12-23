/**
 * «Маячок» — рассылка новостей из админки в соцсети (Google Apps Script).
 *
 * Как подключить:
 *  1. script.google.com → «Новый проект».
 *  2. Вставьте этот код в файл Code.gs.
 *  3. Ключи интеграций можно не прописывать здесь: заполните их в админке сайта —
 *     «Настройки» → «API-ключи соцсетей» (раздел защищён кодом Google Authenticator).
 *     Тогда они приходят в запросе в объекте "credentials" (см. формат ниже), и скрипт
 *     берёт их оттуда. Если серверный ключ не передан, используется значение из
 *     «Настройки проекта» → «Свойства скрипта» (Script Properties):
 *       TELEGRAM_BOT_TOKEN   — токен бота от @BotFather
 *       TELEGRAM_CHANNEL     — @username канала или числовой id (например, -1001234567890)
 *       VK_TOKEN             — токен сообщества (права: wall, photos)
 *       VK_GROUP_ID          — числовой id сообщества (без минуса)
 *       IG_USER_ID           — id бизнес-аккаунта Instagram
 *       IG_TOKEN             — долгоживущий токен Graph API
 *  4. «Развернуть» → «Новое развёртывание» → тип «Веб-приложение»,
 *     «Запуск от имени: я», «Доступ: все, у кого есть ссылка» → скопируйте URL вида
 *     https://script.google.com/macros/s/…/exec.
 *  5. Вставьте URL в private/config/social.php → gas_webhook_url.
 *
 * Формат запроса из админки (каждая включённая сеть приходит отдельным запросом,
 * в нём только те фото и видео, которые отмечены для этой сети):
 * {
 *   "action": "publish",
 *   "platform": "telegram",
 *   "title": "Новогодний мастер-класс",
 *   "mode": "announce",            // announce — анонс, full — полная новость
 *   "announce": true,
 *   "text": "Текст анонса…",       // готовый текст: анонс или полный текст новости
 *   "excerpt": "…",                // поле «Текст анонса» из админки (может быть пустым)
 *   "post_url": "https://…/#news/<id>",
 *   "photos": [{ "url": "https://…", "caption": "…" }],
 *   "videos": [{ "url": "https://…", "caption": "…" }],
 *   "video": { … } | null,         // совместимость: первое видео
 *   "platforms": {
 *     "telegram": { "enabled": true, "photos": [0], "videos": [0], "video": true },
 *     "vk": { "enabled": false, "photos": [], "videos": [], "video": false },
 *     "instagram": { "enabled": false, "photos": [], "videos": [], "video": false }
 *   },
 *   "credentials": {                       // ключи из админки (необязательно)
 *     "TELEGRAM_BOT_TOKEN": "…",
 *     "TELEGRAM_CHANNEL": "@mayachok_channel"
 *   }
 * }
 *
 * Как собирается сообщение:
 *  - заголовок;
 *  - пустая строка, затем text (анонс или полный текст — уже подготовлен админкой);
 *  - пустая строка, затем либо «Читать далее: <ссылка>» (режим анонса),
 *    либо просто ссылка на новость (режим полной новости).
 * Видео для Telegram скачивается через UrlFetchApp.fetch() и отправляется как sendVideo.
 */

// Ключи, пришедшие в запросе из админки (имеют приоритет над Script Properties).
var PAYLOAD_CREDENTIALS = {};

function doPost(e) {
  var response = { ok: true, results: [] };
  try {
    if (!e || !e.postData || !e.postData.contents) {
      throw new Error('Пустой запрос');
    }
    var data = JSON.parse(e.postData.contents);
    PAYLOAD_CREDENTIALS = {};
    if (data.credentials && typeof data.credentials === 'object') {
      Object.keys(data.credentials).forEach(function (key) {
        if (typeof data.credentials[key] === 'string') {
          PAYLOAD_CREDENTIALS[key] = data.credentials[key];
        }
      });
    }
    var platforms = data.platforms || {};

    Object.keys(platforms).forEach(function (name) {
      var cfg = platforms[name] || {};
      if (!cfg.enabled) {
        return;
      }
      var photos = (cfg.photos || [])
        .map(function (index) {
          return (data.photos || [])[index];
        })
        .filter(Boolean);
      var videos = (cfg.videos || [])
        .map(function (index) {
          return (data.videos || [])[index];
        })
        .filter(Boolean);
      if (!videos.length && cfg.video && data.video) {
        videos = [data.video];
      }

      try {
        var result;
        if (name === 'telegram') {
          result = sendTelegram_(data, photos, videos);
        } else if (name === 'vk') {
          result = sendVk_(data, photos, videos);
        } else if (name === 'instagram') {
          result = sendInstagram_(data, photos, videos);
        } else {
          result = { ok: false, message: 'Неизвестная платформа: ' + name };
        }
        response.results.push({ platform: name, ok: result.ok, message: result.message });
      } catch (err) {
        response.results.push({ platform: name, ok: false, message: String(err) });
      }
    });
  } catch (err) {
    response = { ok: false, error: String(err) };
  }
  return ContentService.createTextOutput(JSON.stringify(response)).setMimeType(
    ContentService.MimeType.JSON
  );
}

function prop_(name) {
  // 1) ключ из админки сайта (объект credentials в запросе), 2) Script Properties.
  if (Object.prototype.hasOwnProperty.call(PAYLOAD_CREDENTIALS, name)) {
    var value = PAYLOAD_CREDENTIALS[name];
    if (typeof value === 'string' && value !== '') {
      return value;
    }
  }
  return PropertiesService.getScriptProperties().getProperty(name) || '';
}

function truncate_(text, max) {
  text = String(text || '');
  return text.length > max ? text.slice(0, max - 1) + '…' : text;
}

/**
 * Текст публикации: заголовок, затем текст (анонс или полный), затем ссылка.
 * В режиме анонса перед ссылкой добавляется «Читать далее».
 */
function composeText_(data, maxLength) {
  var announce = data.announce === true || data.mode === 'announce';
  var parts = [];
  if (data.title) {
    parts.push(String(data.title));
  }
  if (data.text) {
    parts.push(String(data.text));
  }
  var url = data.post_url || '';
  if (announce) {
    parts.push('Читать далее: ' + url);
  } else if (url) {
    parts.push(url);
  }
  return truncate_(parts.join('\n\n').trim(), maxLength);
}

/* ------------------------------ Telegram ------------------------------ */

function sendTelegram_(data, photos, videos) {
  var token = prop_('TELEGRAM_BOT_TOKEN');
  var chat = prop_('TELEGRAM_CHANNEL');
  if (!token || !chat) {
    return {
      ok: false,
      message: 'Задайте TELEGRAM_BOT_TOKEN и TELEGRAM_CHANNEL в свойствах скрипта',
    };
  }
  var api = 'https://api.telegram.org/bot' + token + '/';

  // Основной текст: анонс + «Читать далее» или полная новость + ссылка.
  var message = tgPost_(api + 'sendMessage', {
    chat_id: chat,
    text: composeText_(data, 4000),
    disable_web_page_preview: 'false',
  });
  if (!message.ok) {
    return { ok: false, message: 'sendMessage: ' + (message.description || 'ошибка') };
  }

  // Фото отправляются по URL — Telegram скачивает их сам.
  var list = photos.slice(0, 10);
  if (list.length === 1) {
    var single = tgPost_(api + 'sendPhoto', {
      chat_id: chat,
      photo: list[0].url,
      caption: truncate_(list[0].caption || '', 900),
    });
    if (!single.ok) {
      return { ok: false, message: 'sendPhoto: ' + (single.description || 'ошибка') };
    }
  } else if (list.length > 1) {
    var media = list.map(function (photo) {
      var item = { type: 'photo', media: photo.url };
      if (photo.caption) {
        item.caption = truncate_(photo.caption, 900);
      }
      return item;
    });
    var album = tgPost_(api + 'sendMediaGroup', {
      chat_id: chat,
      media: JSON.stringify(media),
    });
    if (!album.ok) {
      return { ok: false, message: 'sendMediaGroup: ' + (album.description || 'ошибка') };
    }
  }

  // Видео: скачиваем через UrlFetchApp и пересылаем в Telegram (sendVideo).
  var videoNotes = [];
  videos.slice(0, 5).forEach(function (video, index) {
    try {
      var fetched = UrlFetchApp.fetch(video.url, { muteHttpExceptions: true });
      if (fetched.getResponseCode() < 200 || fetched.getResponseCode() >= 300) {
        throw new Error('HTTP ' + fetched.getResponseCode());
      }
      var sent = tgPost_(api + 'sendVideo', {
        chat_id: String(chat),
        caption: truncate_(video.caption || '', 900),
        video: fetched.getBlob().setName('video-' + (index + 1) + '.mp4'),
        supports_streaming: 'true',
      });
      if (!sent.ok) {
        throw new Error(sent.description || 'sendVideo не выполнен');
      }
    } catch (err) {
      videoNotes.push('видео ' + (index + 1) + ': ' + err);
    }
  });

  if (videoNotes.length) {
    return { ok: true, message: 'текст и фото отправлены; ' + videoNotes.join('; ') };
  }
  return { ok: true, message: 'отправлено' };
}

function tgPost_(url, payload) {
  var res = UrlFetchApp.fetch(url, {
    method: 'post',
    payload: payload,
    muteHttpExceptions: true,
  });
  var body = res.getContentText();
  try {
    return JSON.parse(body);
  } catch (err) {
    return { ok: false, description: body };
  }
}

/* ------------------------------ ВКонтакте ----------------------------- */

function sendVk_(data, photos, videos) {
  var token = prop_('VK_TOKEN');
  var groupId = String(prop_('VK_GROUP_ID')).replace(/^-/, '');
  if (!token || !groupId) {
    return { ok: false, message: 'Задайте VK_TOKEN и VK_GROUP_ID в свойствах скрипта' };
  }

  var message = composeText_(data, 3800);
  // Видео напрямую через API сообщества не загрузить — добавляем ссылки на ролики.
  videos.forEach(function (video) {
    if (video.url) {
      message += '\n\nВидео' + (video.caption ? ' (' + video.caption + ')' : '') + ': ' + video.url;
    }
  });

  var attachments = [];
  photos.slice(0, 10).forEach(function (photo) {
    try {
      var server = vkApi_('photos.getWallUploadServer', { group_id: groupId }, token);
      if (!server.response || !server.response.upload_url) {
        return;
      }
      var uploadRes = UrlFetchApp.fetch(server.response.upload_url, {
        method: 'post',
        payload: { photo: UrlFetchApp.fetch(photo.url, { muteHttpExceptions: true }).getBlob() },
        muteHttpExceptions: true,
      });
      var uploaded = JSON.parse(uploadRes.getContentText());
      var saved = vkApi_(
        'photos.saveWallPhoto',
        {
          group_id: groupId,
          photo: uploaded.photo,
          hash: uploaded.hash,
          server: uploaded.server,
        },
        token
      );
      var savedPhoto = saved.response && saved.response[0];
      if (savedPhoto) {
        attachments.push('photo' + savedPhoto.owner_id + '_' + savedPhoto.id);
      }
    } catch (err) {
      // Одно фото не загрузилось — публикуем остальные.
    }
  });

  var wall = vkApi_(
    'wall.post',
    {
      owner_id: '-' + groupId,
      from_group: 1,
      message: truncate_(message, 4000),
      attachments: attachments.join(','),
    },
    token
  );
  if (wall.response && wall.response.post_id) {
    return { ok: true, message: 'запись создана (post_id ' + wall.response.post_id + ')' };
  }
  return { ok: false, message: 'wall.post: ' + JSON.stringify(wall.error || wall) };
}

function vkApi_(method, params, token) {
  params.access_token = token;
  params.v = '5.199';
  var res = UrlFetchApp.fetch('https://api.vk.com/method/' + method, {
    method: 'post',
    payload: params,
    muteHttpExceptions: true,
  });
  try {
    return JSON.parse(res.getContentText());
  } catch (err) {
    return { error: { error_msg: res.getContentText() } };
  }
}

/* ------------------------------ Instagram ----------------------------- */

function sendInstagram_(data, photos, videos) {
  var token = prop_('IG_TOKEN');
  var userId = prop_('IG_USER_ID');
  if (!token || !userId) {
    return { ok: false, message: 'Задайте IG_TOKEN и IG_USER_ID в свойствах скрипта' };
  }
  var caption = composeText_(data, 2000);
  var base = 'https://graph.facebook.com/v21.0/' + userId;

  // Instagram не принимает видео и фото одним постом: сначала ролики (Reels), затем фото.
  var items = [];
  videos.slice(0, 3).forEach(function (video, index) {
    items.push({
      media_type: 'REELS',
      video_url: video.url,
      caption: index === 0 ? caption : '',
      share_to_feed: 'true',
    });
  });
  photos.slice(0, 10).forEach(function (photo) {
    items.push({ image_url: photo.url, caption: items.length === 0 ? caption : '' });
  });
  if (!items.length) {
    return { ok: false, message: 'нет медиа для Instagram' };
  }

  var published = 0;
  for (var i = 0; i < items.length; i++) {
    var item = items[i];
    item.access_token = token;
    var created = igPost_(base + '/media', item);
    if (!created.id) {
      return {
        ok: published > 0,
        message: 'media: ' + JSON.stringify(created.error || created) + ' (опубликовано: ' + published + ')',
      };
    }
    var done = igPost_(base + '/media_publish', { creation_id: created.id, access_token: token });
    if (!done.id) {
      return {
        ok: published > 0,
        message: 'media_publish: ' + JSON.stringify(done.error || done),
      };
    }
    published++;
  }
  return { ok: true, message: 'опубликовано: ' + published };
}

function igPost_(url, payload) {
  var res = UrlFetchApp.fetch(url, {
    method: 'post',
    payload: payload,
    muteHttpExceptions: true,
  });
  try {
    return JSON.parse(res.getContentText());
  } catch (err) {
    return { error: { message: res.getContentText() } };
  }
}
