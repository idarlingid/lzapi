<p align="center">
  <h1 align="center">lzapi</h1>
  <p align="center">PHP SDK для <a href="https://lolz.live">LOLZ Forum</a> и <a href="https://lzt.market">LZT Market</a></p>
</p>

<p align="center">
  <a href="https://packagist.org/packages/lzteam/lzapi"><img src="https://img.shields.io/packagist/v/lzteam/lzapi.svg?style=flat-square" alt="Packagist Version"></a>
  <a href="https://packagist.org/packages/lzteam/lzapi"><img src="https://img.shields.io/packagist/php-v/lzteam/lzapi.svg?style=flat-square" alt="PHP Version"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square" alt="License"></a>
  <a href="https://github.com/idarlingid/lzapi/actions"><img src="https://img.shields.io/github/actions/workflow/status/idarlingid/lzapi/ci.yml?style=flat-square&label=CI" alt="CI"></a>
</p>

---

## Возможности

- **234 эндпоинта** — Forum (144) + Market (90)
- **Авто-генерация** методов и параметров из OpenAPI-схем
- **Авто-ретрай** на 429 / 502 / 503 с exponential backoff + jitter
- **Прокси** — HTTP / HTTPS / SOCKS5
- **Типизированные исключения** — `AuthException`, `RateLimitException`, `ServerException`
- **PHP 8.1+** — named arguments, union types, readonly properties
- **CI/CD** — GitHub Actions для тестов и релизов

---

## Содержание

- [Установка](#установка)
- [Быстрый старт](#быстрый-старт)
- [Опции клиента](#опции-клиента)
- [Прокси](#прокси)
- [Авто-retry](#авто-retry)
- [Обработка ошибок](#обработка-ошибок)
- [Forum API](#forum-api)
  - [Категории и форумы](#категории-и-форумы)
  - [Темы (Threads)](#темы-threads)
  - [Посты (Posts)](#посты-posts)
  - [Пользователи (Users)](#пользователи-users)
  - [Личные сообщения (Conversations)](#личные-сообщения-conversations)
  - [Профиль-посты](#профиль-посты)
  - [Поиск](#поиск)
  - [Теги](#теги)
  - [Чатбокс](#чатбокс)
  - [Уведомления](#уведомления)
  - [Конкурсы](#конкурсы)
- [Market API](#market-api)
  - [Категории аккаунтов](#категории-аккаунтов)
  - [Управление лотами](#управление-лотами)
  - [Покупка](#покупка)
  - [Корзина](#корзина)
  - [Профиль и баланс](#профиль-и-баланс)
  - [Платежи и переводы](#платежи-и-переводы)
  - [Steam-специфичное](#steam-специфичное)
- [Кодогенерация](#кодогенерация)
- [Структура проекта](#структура-проекта)
- [CI/CD](#cicd)
- [Лицензия](#лицензия)

---

## Установка

```bash
composer require lzteam/lzapi
```

### Требования

- PHP >= 8.1
- ext-curl
- ext-json

---

## Быстрый старт

```php
use Lzteam\Api\Client;

$client = new Client(token: 'YOUR_TOKEN');

// Forum — получить пользователя
$user = $client->forum->getUser(userId: 2410024);
echo $user['user']['username'];

// Market — поиск Steam-аккаунтов до 100₽
$items = $client->market->getSteamItems(pmax: 100.0, orderBy: 'price_to_up');
foreach ($items['items'] as $item) {
    echo $item['title'] . ' — ' . $item['price'] . "₽\n";
}

// Market — быстрая покупка
$result = $client->market->fastBuy(itemId: 123456, price: 50.0);
```

Можно использовать клиенты отдельно:

```php
use Lzteam\Api\Forum\ForumClient;
use Lzteam\Api\Market\MarketClient;

$forum  = new ForumClient(token: 'YOUR_TOKEN');
$market = new MarketClient(token: 'YOUR_TOKEN');
```

---

## Опции клиента

| Опция | Тип | По умолчанию | Описание |
|-------|-----|-------------|----------|
| `token` | `string` | **обязательно** | Bearer-токен |
| `forumBaseUrl` | `?string` | `https://prod-api.lolz.live` | Базовый URL форума |
| `marketBaseUrl` | `?string` | `https://prod-api.lzt.market` | Базовый URL маркета |
| `proxy` | `?string` | `null` | URL прокси |
| `maxRetries` | `int` | `5` | Максимум повторных попыток |
| `timeout` | `float` | `300.0` | Таймаут запроса (секунды) |
| `guzzleOptions` | `array` | `[]` | Дополнительные опции Guzzle |

```php
$client = new Client(
    token: 'YOUR_TOKEN',
    proxy: 'socks5://127.0.0.1:1080',
    maxRetries: 3,
    timeout: 60.0,
);
```

---

## Прокси

Поддерживаются любые прокси, совместимые с Guzzle:

```php
// HTTP
$client = new Client(token: 'TOKEN', proxy: 'http://user:pass@proxy.example.com:8080');

// SOCKS5
$client = new Client(token: 'TOKEN', proxy: 'socks5://127.0.0.1:1080');

// Разные прокси для форума и маркета
$forum  = new ForumClient(token: 'TOKEN', proxy: 'socks5://127.0.0.1:1080');
$market = new MarketClient(token: 'TOKEN', proxy: 'http://proxy:8080');
```

---

## Авто-retry

SDK автоматически повторяет запросы при транзиентных ошибках:

| Код | Тип | Поведение |
|-----|-----|-----------|
| **429** | Rate Limit | Учитывает заголовок `Retry-After` |
| **502** | Bad Gateway | Exponential backoff + jitter |
| **503** | Service Unavailable | Exponential backoff + jitter |

По умолчанию — до **5 попыток**, начиная с **1 секунды**, максимум **60 секунд** между попытками. Jitter ±25% для предотвращения thundering herd.

Клиентские ошибки (400, 401, 403, 404) **не** ретраятся — повтор бессмыслен.

---

## Обработка ошибок

```php
use Lzteam\Api\Exception\ApiException;
use Lzteam\Api\Exception\AuthException;
use Lzteam\Api\Exception\RateLimitException;
use Lzteam\Api\Exception\ServerException;

try {
    $result = $client->forum->getThread(threadId: 123);
} catch (AuthException $e) {
    // 401 / 403 — невалидный токен или нет прав
    echo "Auth error: " . $e->getMessage();
} catch (RateLimitException $e) {
    // 429 — исчерпаны все retry-попытки
    echo "Rate limited: " . $e->getMessage();
} catch (ServerException $e) {
    // 502 / 503 — сервер недоступен после всех попыток
    echo "Server error: " . $e->getMessage();
} catch (ApiException $e) {
    // Любая другая ошибка API (404, 400, ...)
    echo "API error [{$e->getCode()}]: " . $e->getMessage();
}
```

### Иерархия исключений

```
RuntimeException
└── ApiException
    ├── AuthException        (401, 403)
    ├── RateLimitException   (429)
    └── ServerException      (5xx)
```

---

## Forum API

Базовый URL: `https://prod-api.lolz.live`

### Категории и форумы

```php
// Категории
$client->forum->getCategories();
$client->forum->getCategory(categoryId: 5);

// Форумы
$client->forum->getForums();
$client->forum->getForumsGrouped();
$client->forum->getForum(forumId: 876);

// Подписки на форумы
$client->forum->followForum(forumId: 876);
$client->forum->unfollowForum(forumId: 876);
$client->forum->getFollowedForums();
$client->forum->getForumFollowers(forumId: 876);
```

### Темы (Threads)

```php
// Список и создание
$client->forum->getThreads(forumId: 876, page: 1, limit: 20);
$client->forum->createThread(
    forumId: 876,
    threadTitle: 'Заголовок',
    postBody: 'Текст первого поста',
    threadTags: 'тег1,тег2',
);

// Операции с темой
$client->forum->getThread(threadId: 123);
$client->forum->editThread(threadId: 123, threadTitle: 'Новый заголовок');
$client->forum->deleteThread(threadId: 123, reason: 'причина');
$client->forum->bumpThread(threadId: 123);
$client->forum->moveThread(threadId: 123, newForumId: 456);
$client->forum->hideThread(threadId: 123);

// Звёздочки и подписки
$client->forum->starThread(threadId: 123);
$client->forum->unstarThread(threadId: 123);
$client->forum->followThread(threadId: 123);
$client->forum->unfollowThread(threadId: 123);
$client->forum->getFollowedThreads();

// Ленты
$client->forum->getNewThreads();
$client->forum->getRecentThreads(days: 7, limit: 20);

// Опросы
$client->forum->getThreadPoll(threadId: 123);
$client->forum->voteThreadPoll(threadId: 123, responseId: 2);
```

### Посты (Posts)

```php
$client->forum->getPosts(threadId: 123, page: 1);
$client->forum->createPost(threadId: 123, postBody: 'Ответ на тему');
$client->forum->editPost(postId: 456, postBody: 'Исправленный текст');
$client->forum->deletePost(postId: 456);

// Лайки
$client->forum->likePost(postId: 456);
$client->forum->unlikePost(postId: 456);
$client->forum->getPostLikes(postId: 456);

// Комментарии к постам
$client->forum->getPostComments(postId: 456);
$client->forum->createPostComment(postId: 456, commentBody: 'Комментарий');

// Вложения
$client->forum->getPostAttachments(postId: 456);
```

### Пользователи (Users)

```php
$client->forum->getUsers(page: 1);
$client->forum->getUser(userId: 123);
$client->forum->findUser(username: 'nickname');

// Подписки
$client->forum->followUser(userId: 123);
$client->forum->unfollowUser(userId: 123);
$client->forum->getUserFollowers(userId: 123);
$client->forum->getUserFollowings(userId: 123);

// Аватар и фон
$client->forum->uploadAvatar(userId: 123);
$client->forum->deleteAvatar(userId: 123);
$client->forum->uploadBackground(userId: 123);

// Лайки и таймлайн
$client->forum->getUserLikes(userId: 123);
$client->forum->getUserTimeline(userId: 123);
$client->forum->getIgnoredUsers();
```

### Личные сообщения (Conversations)

```php
$client->forum->getConversations(page: 1);
$client->forum->createConversation(
    conversationTitle: 'Привет',
    recipients: 'username',
    messageBody: 'Текст сообщения',
);
$client->forum->getConversation(conversationId: 789);

// Сообщения
$client->forum->getConversationMessages(conversationId: 789);
$client->forum->sendConversationMessage(conversationId: 789, messageBody: 'Ответ');
$client->forum->editConversationMessage(conversationId: 789, messageId: 100, messageBody: 'Исправлено');
$client->forum->deleteConversationMessage(conversationId: 789, messageId: 100);

// Управление
$client->forum->markConversationRead(conversationId: 789);
$client->forum->markAllConversationsRead();
$client->forum->starConversation(conversationId: 789);
$client->forum->kickConversationParticipant(conversationId: 789, userId: 456);
$client->forum->inviteConversationParticipant(conversationId: 789, recipients: 'user2');
$client->forum->searchConversations(q: 'поиск');
```

### Профиль-посты

```php
$client->forum->getUserProfilePosts(userId: 123);
$client->forum->createProfilePost(userId: 123, postBody: 'Пост на стену');
$client->forum->getProfilePost(profilePostId: 456);
$client->forum->editProfilePost(profilePostId: 456, postBody: 'Обновлённый текст');
$client->forum->deleteProfilePost(profilePostId: 456);

$client->forum->likeProfilePost(profilePostId: 456);
$client->forum->stickProfilePost(profilePostId: 456);
```

### Поиск

```php
$client->forum->searchThreads(q: 'запрос', forumId: 876);
$client->forum->searchPosts(q: 'запрос');
$client->forum->searchProfilePosts(q: 'запрос');
$client->forum->searchUsers(q: 'nickname');
$client->forum->searchTagged(tag: 'тег');
$client->forum->getSearchResults(searchId: 999);
```

### Теги

```php
$client->forum->getPopularTags();
$client->forum->getAllTags();
$client->forum->getTag(tagId: 42);
$client->forum->findTags(tag: 'запрос');
```

### Чатбокс

```php
$client->forum->getChatboxMessages(limit: 50);
$client->forum->postChatboxMessage(messageBody: 'Привет чат!');
$client->forum->editChatboxMessage(messageId: 100, messageBody: 'Исправлено');
$client->forum->deleteChatboxMessage(messageId: 100);

$client->forum->getChatboxOnline();
$client->forum->getChatboxLeaderboard();
$client->forum->ignoreChatboxUser(userId: 456);
$client->forum->unignoreChatboxUser(userId: 456);
```

### Уведомления

```php
$client->forum->getNotificationContent(notificationId: 555);
$client->forum->markNotificationsRead();
```

### Конкурсы

```php
$client->forum->createContest(
    forumId: 876,
    threadTitle: 'Розыгрыш',
    postBody: 'Условия конкурса',
    countWinners: 3,
    lengthValue: 7,
    lengthOption: 'days',
);
$client->forum->finishContest(threadId: 123);
$client->forum->createClaim(threadId: 123, comment: 'Жалоба');
```

---

## Market API

Базовый URL: `https://prod-api.lzt.market`

> Для доступа к Market API необходимо **200+ симпатий** на форуме или активная подписка.

### Категории аккаунтов

```php
// Все категории
$client->market->getLatestItems(page: 1, orderBy: 'pdate_to_down');

// По платформам
$client->market->getSteamItems(pmin: 10, pmax: 500, game: 'CS2');
$client->market->getFortniteItems(orderBy: 'price_to_up');
$client->market->getRiotItems();
$client->market->getMihoyoItems();
$client->market->getSupercellItems();
$client->market->getBattlenetItems();
$client->market->getEpicgamesItems();
$client->market->getDiscordItems();
$client->market->getTelegramItems();
$client->market->getInstagramItems();
$client->market->getTiktokItems();
$client->market->getChatgptItems();
$client->market->getRobloxItems();
$client->market->getMinecraftItems();
$client->market->getEaItems();
$client->market->getVpnItems();

// Параметры и игры категории
$client->market->getCategoryGames(categoryName: 'steam');
$client->market->getCategoryParams(categoryName: 'steam');
```

### Управление лотами

```php
// Просмотр
$client->market->getItem(itemId: 123456);
$client->market->getItemImage(itemId: 123456);
$client->market->getAiPrice(itemId: 123456);

// Листинг
$client->market->addItem(
    title: 'Steam аккаунт с CS2',
    price: 100.0,
    categoryId: 1,
    currency: 'rub',
    itemOrigin: 'autoreg',
);

// Редактирование
$client->market->editItem(itemId: 123456, price: 150.0, title: 'Обновлённый');
$client->market->deleteItem(itemId: 123456);

// Видимость
$client->market->bumpItem(itemId: 123456);
$client->market->enableAutoBump(itemId: 123456);
$client->market->disableAutoBump(itemId: 123456);
$client->market->stickItem(itemId: 123456);
$client->market->unstickItem(itemId: 123456);

// Избранное и теги
$client->market->favoriteItem(itemId: 123456);
$client->market->unfavoriteItem(itemId: 123456);
$client->market->addItemTag(itemId: 123456, tagId: 5);
$client->market->removeItemTag(itemId: 123456, tagId: 5);

// Прочее
$client->market->changeItemOwner(itemId: 123456, username: 'buyer', secretAnswer: 'answer');
$client->market->changeItemPassword(itemId: 123456);
$client->market->refuseGuarantee(itemId: 123456);
$client->market->saveItemNote(itemId: 123456, note: 'Заметка продавца');
```

### Покупка

```php
// Мгновенная покупка
$client->market->fastBuy(itemId: 123456, price: 50.0);

// Покупка с проверкой
$client->market->checkAccount(itemId: 123456);
$client->market->confirmBuy(itemId: 123456);

// Резервирование (300 секунд)
$client->market->reserveItem(itemId: 123456, price: 50.0);
$client->market->cancelReserve(itemId: 123456);
```

### Корзина

```php
$client->market->getCart();
$client->market->addToCart(itemId: 123456);
$client->market->removeFromCart(itemId: 123456);
```

### Профиль и баланс

```php
$client->market->getMe();
$client->market->editMe(maxDiscountPercent: 15);
$client->market->getClaims(page: 1);
$client->market->createMarketClaim(itemId: 123456, comment: 'Проблема');

// Мои товары / заказы
$client->market->getMyItems(status: 'active');
$client->market->getUserItems(userId: 123);
$client->market->getUserOrders(userId: 123);
$client->market->getItemStates();
$client->market->getFavoriteItems();
$client->market->getViewedItems();
```

### Платежи и переводы

```php
$client->market->getUserPayments(userId: 123);
$client->market->transferBalance(
    userId: 456,
    amount: 100.0,
    currency: 'rub',
    secretAnswer: 'answer',
    comment: 'За аккаунт',
);

// Обмен валют
$client->market->getExchangeRates();
$client->market->exchangeCurrency(amount: 100.0, fromCurrency: 'rub', toCurrency: 'usd');
$client->market->getCurrency();

// Счета
$client->market->getInvoices();
$client->market->createInvoice(amount: 500.0, currency: 'rub');
$client->market->getInvoice(invoiceId: 789);
```

### Steam-специфичное

```php
$client->market->getSteamPreview(itemId: 123456);
$client->market->getInventoryValue(itemId: 123456, appId: 730);
$client->market->getSteamValue(link: 'https://steamcommunity.com/id/example');

// Mafile (Steam Guard)
$client->market->getMafile(itemId: 123456);
$client->market->addMafile(itemId: 123456, mafile: '{"shared_secret":"..."}');
$client->market->deleteMafile(itemId: 123456);
$client->market->confirmSda(itemId: 123456);

// Коды
$client->market->getGuardCode(itemId: 123456);
$client->market->getEmailCode(itemId: 123456);
$client->market->getTempEmailPassword(itemId: 123456);
```

---

## Кодогенерация

Методы клиентов генерируются из OpenAPI 3.1 JSON-схем. Код уже сгенерирован, но можно перегенерировать из обновлённых схем:

```bash
php codegen/generate.php
```

С параметрами:

```bash
php codegen/generate.php \
  --forum-schema=path/to/forum.json \
  --market-schema=path/to/market.json \
  --output-dir=src
```

Генератор читает OpenAPI JSON и создаёт:
- `src/Forum/ForumClient.php` — 144 метода
- `src/Market/MarketClient.php` — 90 методов

CI автоматически проверяет, что сгенерированный код актуален (codegen drift check).

---

## Структура проекта

```
lzapi/
├── .github/workflows/
│   ├── ci.yml                     # Тесты PHP 8.1–8.4 + codegen drift
│   └── release.yml                # Тесты + Packagist при релизе
├── codegen/
│   ├── generate.php               # Кодогенератор OpenAPI → PHP
│   └── schemas/
│       ├── forum.json             # OpenAPI 3.1 — Forum API
│       └── market.json            # OpenAPI 3.1 — Market API
├── src/
│   ├── Client.php                 # Фасад: $client->forum / $client->market
│   ├── Exception/
│   │   ├── ApiException.php       # Базовое исключение
│   │   ├── AuthException.php      # 401 / 403
│   │   ├── RateLimitException.php # 429
│   │   └── ServerException.php    # 5xx
│   ├── Forum/
│   │   └── ForumClient.php        # Сгенерированный клиент форума
│   ├── Http/
│   │   └── HttpClient.php         # Guzzle-обёртка: retry, proxy
│   └── Market/
│       └── MarketClient.php       # Сгенерированный клиент маркета
├── tests/
│   ├── ClientTest.php
│   └── HttpClientTest.php
├── composer.json
├── phpunit.xml
└── LICENSE
```

---

## CI/CD

- **`ci.yml`** — запускается на push/PR в `main`: тесты на PHP 8.1–8.4, проверка актуальности кодогена
- **`release.yml`** — запускается при создании GitHub Release: тесты + уведомление Packagist

Для автоматической публикации на Packagist добавьте секреты:
- `PACKAGIST_USERNAME`
- `PACKAGIST_API_TOKEN`

---

## Лицензия

[MIT](LICENSE)
