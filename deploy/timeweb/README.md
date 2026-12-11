# Хостинг Timeweb (licenzium-consalt.ru)

Виртуальный хостинг, аккаунт `ch087944`, сервер `vh482.timeweb.ru`.
Технический адрес (работает и без привязанного домена): http://ch087944.tw1.ru

| Что | Где на хостинге |
| --- | --- |
| Файлы сайта | `~/public_html/` |
| Короткие адреса `/thank`, `/api/lead`, кэширование | `~/public_html/.htaccess` (копия: `deploy/timeweb/.htaccess`) |
| Приём заявок и отправка на почту | `~/public_html/api/lead.php` (копия: `deploy/timeweb/api/lead.php`) |
| Настройки почты с паролем | `~/licenzium-mail.php`, вне папки сайта, доступ только владельцу |

Заявки отправляются через smtp.mail.ru (порт 465) от имени licenzkonsalt@mail.ru с паролем для внешнего приложения.

## Вписать или сменить пароль почты

В консоли SSH:

```bash
nano ~/licenzium-mail.php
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
