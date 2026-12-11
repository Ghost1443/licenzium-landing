# Хостинг Timeweb (licenzium-consalt.ru)

Сайт: **https://licenzium-consalt.ru** (http и www перенаправляются сюда, правило в `.htaccess`).
SSL: бесплатный Let's Encrypt, выпущен в панели Timeweb.

Виртуальный хостинг, аккаунт `ch087944`, сервер `vh482.timeweb.ru`.
Технический адрес (без перенаправления на HTTPS): http://ch087944.tw1.ru

| Что | Где на хостинге |
| --- | --- |
| Файлы сайта | `~/public_html/` |
| Короткие адреса `/thank`, `/api/lead`, кэширование | `~/public_html/.htaccess` (копия: `deploy/timeweb/.htaccess`) |
| Приём заявок и отправка на почту | `~/public_html/api/lead.php` (копия: `deploy/timeweb/api/lead.php`) |
| Настройки почты с паролем | `~/public_html/api/config.php`: закрыт от браузера в `api/.htaccess` и ничего не выводит. Веб-PHP хостинга видит только `public_html`, поэтому файл лежит там |

Заявки отправляются через smtp.mail.ru (порт 465) от имени licenzkonsalt@mail.ru с паролем для внешнего приложения.

## Вписать или сменить пароль почты

В консоли SSH:

```bash
nano ~/public_html/api/config.php
```

Вставьте пароль для внешнего приложения Mail.ru между кавычками в строке `'password' => '',` и сохраните (Ctrl+O, Enter, Ctrl+X).

## Обновить сайт

Из папки проекта:

```bash
python deploy/bust.py
```

```bash
tar -czf - index.html thank.html assets -C deploy/timeweb .htaccess api | ssh -i ~/.ssh/licenzium_timeweb ch087944@vh482.timeweb.ru "cd ~/public_html && tar -xzf - && sed -i 's#<meta name=\"lead-endpoint\" content=\"[^\"]*\">#<meta name=\"lead-endpoint\" content=\"api/lead\">#' index.html"
```

## Журнал ошибок отправки

Ошибки SMTP пишутся в журнал ошибок PHP (раздел «Логи» в панели Timeweb), с пометкой `licenzium lead:`.
