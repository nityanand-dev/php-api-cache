# php-api-cache

A small file cache for slow or rate-limited APIs. One PHP file, with no database or Redis needed.

Use it for gold rates, currency rates, weather, or anything that does not need a new API call for every visitor.

## What it does

- Serves saved data until it expires.
- When data expires, only one request calls the API, even if many visitors arrive together.
- If the API fails, it returns the last good copy and tells you that it is old.

## Use it

Needs PHP 8.0 or newer. Install it with Composer, or copy `src/ApiCache.php` to your project.

```
composer require nityanand-dev/php-api-cache
```

```php
use NityanandDev\ApiCache;

require 'vendor/autoload.php'; // or 'src/ApiCache.php' if you copied the file

$cache = new ApiCache('/home/me/cache');

$result = $cache->get('gold-rate', 60, function () {
    return fetchGoldRate(); // your own API call; throw an exception if it fails
});

echo $result['data']['rate'];

if ($result['stale']) {
    echo 'Last updated ' . $result['age'] . ' seconds ago';
}
```

`60` is how long the data stays fresh, in seconds.

## Settings

| Setting | Meaning | Default |
|---|---|---|
| Cache folder | Where files are saved. Keep it outside your public website folder. | Required |
| `maxStale` | How long an expired copy may be used if the API fails, in seconds | 86400 (1 day) |

## Good to know

- For prices, use a short `maxStale` and show the time, so nobody buys at an old rate.
- Always set a timeout on your API call. See `examples/rates.php`.
- Saved data must be something JSON can hold: text, numbers and arrays.
- It suits a single server. Use Redis if you run several.

## Tests

```
php tests/run.php
```

## Author

<img src="images/nityanand.jpg" alt="Nityanand" width="90">

**Nityanand**, web and app developer in Lucknow, founder of [2nd Code](https://2ndcode.com/).
More of my work: [nityanand.dev](https://nityanand.dev/)

## License

[MIT](LICENSE)
