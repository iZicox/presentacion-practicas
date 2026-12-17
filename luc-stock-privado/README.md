# LUC Stock Privado

Plugin de WordPress + WooCommerce que muestra el inventario disponible de
un producto **solo a usuarios con sesión iniciada**. A los visitantes les
muestra un aviso con enlaces para **iniciar sesión** o **registrarse**.

El enlace **Iniciar sesión** devuelve al visitante al producto desde el
que accedió. El enlace **Registrarse** sigue el flujo normal de registro
y no añade redirecciones de vuelta.

Se inserta en la plantilla de página de producto con el shortcode:

```
[luc_stock_privado]
```

La estructura base del HTML es la misma con sesión y sin sesión; solo
cambian las clases modificadoras y el contenido de `.luc-stock__valor`,
pensados para aplicar CSS personalizado (por ejemplo, desde Elementor Pro).

## Requisitos

- WordPress 5.8 o superior
- PHP 7.4 o superior
- WooCommerce activo

## Instalación

1. Copia la carpeta `luc-stock-privado` en `wp-content/plugins/`
   (o instala `luc-stock-privado.zip` desde Plugins → Añadir nuevo → Subir plugin).
2. Activa el plugin.

## Cómo usarlo

1. Activa el plugin y comprueba que WooCommerce está activo.
2. Si quieres que aparezca el enlace **Registrarse**, activa la opción
   "Permitir a los clientes crear una cuenta en la página Mi cuenta" en
   **WooCommerce → Ajustes → Cuentas y privacidad**. Si usas una página de
   registro propia, pásala con el atributo `url_registro`.
3. Si tu página de acceso no es `wp-login.php`, indica su URL con el
   atributo `url_login`. Por ejemplo:
   ```
   [luc_stock_privado url_login="https://tusitio.com/acceder/"]
   ```
4. Edita la plantilla de la página de producto (con Elementor Pro o con el
   editor de plantillas del tema) y añade un widget **Shortcode** donde
   quieras mostrar el stock.
5. Pega el shortcode:
   ```
   [luc_stock_privado]
   ```
6. Guarda, purga la caché si la tienes activada y prueba en una ventana de
   incógnito: los enlaces solo se muestran a los visitantes sin sesión.

Para un visitante sin sesión, el shortcode pinta:

```
DISPONIBILIDAD
Inicia sesión o regístrate para ver stock disponible
Iniciar sesión  ·  Registrarse
```

Para un usuario con sesión iniciada, pinta la cantidad y el estado:

```
DISPONIBILIDAD
12 unidades disponibles
```

### En Elementor Pro

1. Plantillas → Plantilla de producto (Producto individual).
2. Añade un widget **Shortcode** donde quieras mostrar el stock.
3. Pega `[luc_stock_privado]`.

### Personalizar los enlaces

```
[luc_stock_privado enlace_registro="no"]
[luc_stock_privado enlace_login="no"]
[luc_stock_privado texto_login="Entrar" texto_registro="Crear cuenta"]
[luc_stock_privado url_login="https://tusitio.com/acceder/"]
[luc_stock_privado url_registro="https://tusitio.com/registro/"]
```

En la tabla de [atributos del shortcode](#atributos-del-shortcode) tienes
todas las opciones.

### Volver al producto después del login

Cuando un visitante está en el producto A y pulsa **Iniciar sesión**, el
plugin quiere devolverlo al producto A después de autenticarse. Para ello:

1. El enlace de acceso incluye el producto actual en `redirect_to`, que es
   el parámetro estándar de WordPress.
2. El enlace de acceso añade también `luc_stock_destino` y el JavaScript
   del plugin guarda el producto en una cookie llamada
   `luc_stock_destino`. El enlace de registro no añade este parámetro.
3. Después de autenticarse, el plugin guarda ese destino en un transient
   del usuario y lo usa para redirigir al producto. Esto funciona aunque
   tu página de login personalizada no lea `redirect_to`.
4. Si el formulario de acceso manda al usuario a Mi cuenta, al escritorio
   o a otra página del front-end, el plugin lo redirige igualmente al
   producto en la primera carga de página.

El flujo funciona con:

- `wp-login.php` y formularios que usan `wp_login_form()`.
- La página **Mi cuenta** de WooCommerce.
- Formularios personalizados que autentican con `wp_signon()` o con el
  sistema de login de WordPress.

No funciona si la página de login usa un sistema de autenticación
completamente ajeno a WordPress que no crea la cookie de autenticación
(`wp_set_auth_cookie()`).

Solo el enlace **Iniciar sesión** activa este flujo. Si el visitante llega
al login desde otro enlace o desde otra página, no hay cookie de destino y
el plugin no lo redirige al producto. La cookie del destino dura 15
minutos, el tiempo habitual para completar el acceso.

Si usas una página de acceso personalizada, indica su URL con
`url_login`, por ejemplo `/mi-cuenta/` si usas la página **Mi cuenta** de
WooCommerce. Si tu página ya está registrada con el filtro `login_url` de
WordPress, el plugin la usará automáticamente aunque no pongas
`url_login`.

La página de acceso debe estar en el mismo dominio que la tienda: el
destino se guarda en una cookie de ese dominio.

## Stock actualizado en cada recarga

El HTML de la página no lleva la cifra de stock. En cada carga, el
navegador la pide aparte a `admin-ajax.php`, que no se cachea, y mientras
tanto se muestra «Consultando stock…». Así el dato es siempre actual
aunque la página del producto esté en caché.

Los visitantes sin sesión también hacen esa petición, pero reciben el
aviso con los enlaces, nunca el stock.

Al actualizar el plugin, **purga la caché una vez**: las páginas guardadas
antes no incluyen el script. Si un plugin de optimización retrasa el
JavaScript hasta que el usuario interactúa, excluye `stock-actualizar.js`.

## API de inventario

El stock es el campo `total` que devuelve la API del sistema de inventario
para el **SKU** del producto en WooCommerce. El stock de WooCommerce no se
usa.

El token se define en `wp-config.php`, encima de la línea
`/* That's all, stop editing! */`. No lo escribas en el plugin ni lo subas
al repositorio:

```php
define('LUC_SP_API_TOKEN', 'tu-token');
```

Opcionalmente, para usar otra dirección (por ejemplo, en local):

```php
define('LUC_SP_API_URL', 'http://127.0.0.1:8787/api/wordpress/stock/sku/');
```

- `total` mayor que 0 muestra la cantidad; 0 muestra «Agotado».
- En productos variables se suma el stock del SKU de cada variación, con
  una consulta por SKU.
- Si falta el token o el SKU, o la API falla, se muestra «Stock no
  disponible ahora». El motivo queda en **WooCommerce → Estado →
  Registros**, en `luc-stock-privado`.

## Atributos del shortcode

| Atributo | Por defecto | Descripción |
| --- | --- | --- |
| `id` | producto actual | ID del producto a consultar |
| `etiqueta` | `Disponibilidad` | Texto de la etiqueta superior. Vacío para ocultarla |
| `texto_invitado` | `Inicia sesión o regístrate para ver stock disponible` | Mensaje para visitantes sin sesión |
| `enlace_login` | `si` | `si` muestra el enlace "Iniciar sesión" |
| `enlace_registro` | `si` | `si` muestra el enlace "Registrarse" |
| `url_login` | vacío | URL personalizada de la página de acceso. Si está vacío se usa `wp_login_url()` |
| `url_registro` | vacío | URL personalizada para el registro. Tiene prioridad sobre la detección automática y activa el enlace aunque `enlace_registro="no"` |
| `texto_login` | `Iniciar sesión` | Texto del enlace de acceso |
| `texto_registro` | `Registrarse` | Texto del enlace de registro |
| `cantidad` | `si` | `no` muestra solo el estado, sin la cifra exacta |
| `icono` | automático | `oculto` para quitarlo, o HTML propio (por ejemplo un emoji) |

Ejemplos:

```
[luc_stock_privado]
[luc_stock_privado texto_invitado="Para ver el stock, inicia sesión o crea una cuenta"]
[luc_stock_privado url_login="https://tusitio.com/acceder/"]
[luc_stock_privado url_registro="https://tusitio.com/registro/"]
[luc_stock_privado texto_login="Entrar" texto_registro="Crear cuenta"]
[luc_stock_privado enlace_registro="no"]
[luc_stock_privado enlace_login="no" enlace_registro="si"]
[luc_stock_privado etiqueta="Unidades" cantidad="si"]
[luc_stock_privado icono="oculto"]
```

## Estructura HTML

La estructura base en los dos casos (el visitante añade los enlaces):

```html
<div class="luc-stock luc-stock--invitado" data-luc-stock data-producto="123" data-estado="invitado">
    <div class="luc-stock__contenido">
        <span class="luc-stock__icono" aria-hidden="true">…</span>
        <div class="luc-stock__texto">
            <span class="luc-stock__etiqueta">Disponibilidad</span>
            <span class="luc-stock__valor">
                <span class="luc-stock__mensaje">Inicia sesión o regístrate para ver stock disponible</span>
                <span class="luc-stock__acciones">
                    <a class="luc-stock__enlace luc-stock__enlace--login" href="…" data-luc-stock-destino="…">Iniciar sesión</a>
                    <span class="luc-stock__separador" aria-hidden="true">·</span>
                    <a class="luc-stock__enlace luc-stock__enlace--registro" href="…">Registrarse</a>
                </span>
            </span>
        </div>
    </div>
</div>
```

Con sesión iniciada se mantiene la estructura base y cambia la clase del contenedor:

```html
<div class="luc-stock luc-stock--logueado luc-stock--disponible" data-luc-stock data-producto="123" data-estado="disponible">
    <!-- … misma estructura … -->
</div>
```

Dentro de `.luc-stock__valor` cambia el contenido según el caso:

| Caso | Clases del contenedor | Contenido de `.luc-stock__valor` |
| --- | --- | --- |
| Visitante | `luc-stock--invitado` | `span.luc-stock__mensaje` + `span.luc-stock__acciones` con los enlaces `a.luc-stock__enlace--login` y `a.luc-stock__enlace--registro` |
| Con sesión y cifra | `luc-stock--logueado luc-stock--con-cantidad` | `span.luc-stock__cantidad` + `span.luc-stock__unidad` |
| Con sesión, disponible | `luc-stock--logueado luc-stock--disponible` | `span.luc-stock__estado` con modificador `--disponible` |
| Con sesión, bajo pedido | `luc-stock--logueado luc-stock--bajo-pedido` | `span.luc-stock__estado` con modificador `--bajo-pedido` |
| Con sesión, sin respuesta de la API | `luc-stock--logueado luc-stock--sin-datos` | `span.luc-stock__estado` con modificador `--sin-datos` |
| Con sesión, agotado | `luc-stock--logueado luc-stock--agotado` | `span.luc-stock__estado` con modificador `--agotado` |

El atributo `data-estado` repite el estado para selectores CSS o JavaScript.

## CSS

Ejemplos (para el CSS personalizado de Elementor Pro):

```css
.luc-stock--invitado .luc-stock__valor { color: #6b7280; }
.luc-stock__enlace--registro { color: #16a34a; }
.luc-stock__enlace--login { color: #2563eb; }
.luc-stock--con-cantidad .luc-stock__cantidad { color: #16a34a; }
.luc-stock--agotado .luc-stock__valor { color: #dc2626; }
.luc-stock--bajo-pedido .luc-stock__valor { color: #b45309; }
```

Los estilos base del plugin se pueden desactivar:

```php
add_filter('luc_stock_cargar_css', '__return_false');
```

## Filtros

| Filtro | Descripción |
| --- | --- |
| `luc_stock_usuario_puede_ver` | Decidir quién puede ver el stock (por ejemplo, un rol B2B) |
| `luc_stock_cantidad` | Sustituir la fuente del dato (por ejemplo, el stock del ERP). Recibe la cantidad de WooCommerce o `null` si el producto no gestiona stock |
| `luc_stock_estado` | Cambiar el estado calculado (`con-cantidad`, `disponible`, `bajo-pedido`, `agotado`) a partir de la cantidad final |
| `luc_stock_etiqueta` | Cambiar la etiqueta |
| `luc_stock_texto_invitado` | Cambiar el mensaje para visitantes |
| `luc_stock_texto_login` | Cambiar el texto del enlace de acceso |
| `luc_stock_texto_registro` | Cambiar el texto del enlace de registro |
| `luc_stock_texto_estado` | Cambiar los textos de estado |
| `luc_stock_url_login` | Cambiar la URL final del enlace de acceso |
| `luc_stock_clases` | Añadir o quitar clases del contenedor |
| `luc_stock_html` | Reemplazar por completo el HTML |
| `luc_stock_cargar_css` | Activar o desactivar los estilos base |
| `luc_stock_cargar_js` | Activar o desactivar el JavaScript que guarda el producto de origen (no afecta al que actualiza el stock) |

## Notas

- El dato de stock solo se genera en el servidor para usuarios con permiso:
  los visitantes nunca lo reciben en el HTML.
- Los enlaces solo se muestran a visitantes sin sesión. Si estás conectado
  como administrador verás el stock, no el aviso; prueba en una ventana de
  incógnito. En el editor de Elementor los enlaces tampoco son clicables:
  usa la vista previa.
- El enlace "Iniciar sesión" usa `wp_login_url()` por defecto y vuelve al
  producto después de acceder. Si usas una página de acceso propia, indica
  su URL con `url_login`; el plugin añade `redirect_to` y, además, guarda
  el destino en una cookie para que funcione aunque tu formulario no lea
  ese parámetro.
- El enlace "Registrarse" lleva a la página **Mi cuenta** de WooCommerce
  cuando está activada la opción "Permitir a los clientes crear una cuenta
  en la página Mi cuenta" (WooCommerce → Ajustes → Cuentas y privacidad)
  o, si no, al registro nativo de WordPress. Si no hay ningún registro
  disponible y no se indica una URL propia en `url_registro`, el enlace
  se oculta. Este enlace no guarda el destino ni devuelve al producto;
  solo el enlace "Iniciar sesión" lo hace.
- El flujo de vuelta al producto necesita que el formulario de acceso use
  la autenticación de WordPress (`wp_signon()`, `wp-login.php` o el
  formulario de Mi cuenta de WooCommerce). Un sistema de login externo
  que no cree la cookie de autenticación de WordPress no podrá
  redirigir al producto.
- Con caché de página completa (WP Rocket, LiteSpeed, APO de Cloudflare)
  no hace falta excluir las páginas de producto: ver
  [Stock actualizado en cada recarga](#stock-actualizado-en-cada-recarga).
- El editor de Elementor puede quedarse en «Consultando stock…»: usa la
  vista previa.
- El plugin no oculta el stock que WooCommerce muestra por defecto en la
  plantilla; eso se ajusta por CSS o en la propia plantilla.
