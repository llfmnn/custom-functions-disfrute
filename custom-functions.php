<?php

// Inicio de la sesión y del array de pedido para guardar
//la informacion de los pedidos.
add_action('init', function() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['pedido'])) {
        $_SESSION['pedido'] = [];
    }
}, 1);// Prioridad 1 para que se renderice antes que los demás elementos del codigo.

//Zona horaria de madrid para que no hayan errores con las horas
date_default_timezone_set('Europe/Madrid');


// LOgica de añadir y borrar productos.

//Creamos el init para gestionar los formularios de pedido
add_action('init', function() {
    //Si la peticion no está en post hacemos return y salimos.
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    // Añadir producto al pedido
    //Esto se ejecuta cuando le demos al boton del shortcode de boton_pedir.
    //Se asegura de que el formulario que le ha llegado es añadir pedidos por su producto_id.
    if (isset($_POST['producto_id'])) {
        //Se coge el id del producto desde el formulario
        //Limiamos el valor para evitar que salga codigo html a la vista
        $producto_id     = sanitize_text_field($_POST['producto_id']);
        //Cogemos el nombre del producto y hacemos lo mismo, limpiamos el valor.
        $producto_nombre = sanitize_text_field($_POST['nombre']);
        //Además de coger el valor de precio, lo convertimos en numero decimal
        //Si no viene ningun precio lo ponemos directamente como 0, para evitar mayores errores en la ejecucion.
        $producto_precio = isset($_POST['precio']) ? floatval($_POST['precio']) : 0;

        //Buscar en la tabla de pedidos.
        //Por defecto ponemos en la variable encontrado como false
        $encontrado = false;
        //Recorremos el array de pedido de la sesion para ver que elementos o productos hay ya en la tabla.

        foreach ($_SESSION['pedido'] as &$item) {
            //Si encontramos el id de un producro que vamos a añadir se aumenta la cantidad.
            if ($item['id'] == $producto_id) {
                $item['cantidad']++;
                //Una vez encontrado y duplicado, marcamos la variable encontrado como true y cortamos el bucle.
                $encontrado = true;
                break;
            }
        }
        //Si no lo hemos encontrado, lo añadimos como una nueva linea.
        if (!$encontrado) {
            $_SESSION['pedido'][] = [
                'id'       => $producto_id,
                'nombre'   => $producto_nombre,
                'precio'   => $producto_precio,
                'cantidad' => 1,
            ];
        }

        //Redirigimos a la pagina desde la que sea ha enviado el formuario para evitar reenvios y así volver donde estaba el usuario.
        wp_redirect($_SERVER['HTTP_REFERER']);
        exit;
    }

    // Eliminar producto del pedido
    //Esto se ejecuta cada vez que el usuario le da al boton de eliminar de la tabla
    //Comprueba si se ha enviado el formulario de eliminacion.
    if (isset($_POST['eliminar_id'])) {

        //LE id del producto que hay que borrar con el saneado de texto para evitar problemas con el html
        $eliminar_id = sanitize_text_field($_POST['eliminar_id']);
        //Recorremos el array de pedido de la sesion y buscamos la linea con la que coincida el id
        foreach ($_SESSION['pedido'] as $index => $item) {
            if ($item['id'] == $eliminar_id) {
                //Con el unset borramos la parte del pedido del array
                unset($_SESSION['pedido'][$index]);
                //Reordenamos los valores del array con array_values para que vuelvan a ocupar los mismos indices.
                $_SESSION['pedido'] = array_values($_SESSION['pedido']);
                break;
            }
        }
        //Recargamos para evitar problemas y ver la tabla con los cambios.
        wp_redirect($_SERVER['HTTP_REFERER']);
        exit;
    }
});

// Envio del pedido a webhook de n8n

add_action('init', function() {
    //Si el metodo es post y el campo de pedido_json (id del pedido y pedido de la sesion) existen.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pedido_json'])) {

        //Decodificamos el json y lo convertimos en un array.
        $payload        = json_decode(stripslashes($_POST['pedido_json']), true);
        //este es el nombre del cliente que debe rellenar, con su respectivo saneado de campo.
        $nombre_cliente = isset($_POST['nombre_cliente']) ? sanitize_text_field($_POST['nombre_cliente']) : '';
        //Es tambien un campo rellenable por el usuario con su saneado de campo.
        $mesa_cliente   = isset($_POST['mesa_cliente']) ? sanitize_text_field($_POST['mesa_cliente']) : '';

        //Si el id del pedido viene del pyload lo usamos, si no, usamos uno provisional con PED- mas la fecha y la hora para evitar errores
        $pedido_id = isset($payload['pedido_id']) ? $payload['pedido_id'] : ('PED-' . date('Ymd-His'));
        //La variable de pedido es la lista de productos que vamos a enviar al n8n
        $pedido    = isset($payload['pedido']) ? $payload['pedido'] : [];

        //Con wp_remote_post mandamos el json al webhook de n8n.
        wp_remote_post(
            'https://n8n.adammartin.es/webhook/15159d08-479d-45bc-91e3-ce60f51122d9',
            [
                'method'  => 'POST',
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                //Esto es el json que hay que debe recibir el n8n
                'body'    => wp_json_encode([
                    'pedido_id'      => $pedido_id,
                    'nombre_cliente' => $nombre_cliente,
                    'pedido'         => $pedido,
                    'mesa_cliente'   => $mesa_cliente,

                ]),
            ]
        );

        //Aqui limpiamos el array de sesion para que no se guarden datos anteriores y el usuario pueda seguir haciendo pedidos.
        
        $_SESSION['pedido'] = [];
        //Justo cuando terminamos, se redirige al usuario a la pagina de inicio
        wp_redirect(home_url('/gracias'));
        exit;
    }
});

// Shortcode de boton_pedir, boton de logica de Añadir producto al pedido
//Este shortcode es un boton que aparece en la ficha de cada producto
function boton_pedir_producto($atts) {
    //Accede al objeto del post en el que se encuentra el usuario actualmente, o sea el producto de la carta
    global $post;
    //Recogemos el id del post, o id del producto que es lo mismo.
    $producto_id     = $post->ID;
    //Recogemos el nombre del producto, o bien titulo del post
    $producto_nombre = get_the_title($post->ID);
    //Recogemos el precio del producto previamente creado y asignado
    $producto_precio = get_post_meta($post->ID, 'producto-precio', true);
    //Lo convierte en float y si no hay precio se le asigna 0.
    $producto_precio = $producto_precio ? floatval($producto_precio) : 0;


    // con esos datos generamos un form con metodo post y los imput type hidden
    //Al pulsar el boton se envia el formulario y el Añadir producto al pedido lo lee y lo debe meter en el array de pedido de sesion.
    $html  = '<form method="POST">';
    $html .= '<input type="hidden" name="producto_id" value="' . esc_attr($producto_id) . '">';
    $html .= '<input type="hidden" name="nombre" value="' . esc_attr($producto_nombre) . '">';
    $html .= '<input type="hidden" name="precio" value="' . esc_attr($producto_precio) . '">';
    $html .= '<button type="submit">Añadir a pedidos</button>';
    $html .= '</form>';

    return $html;
}
add_shortcode('boton_pedir', 'boton_pedir_producto');

// SHORTCODE TABLA [tabla_pedidos]
function mostrar_tabla_pedidos() {
    $html = '';



    // Generamos la estructura de la tabla
    // Con este div con overflow-x:auto, podremos desplazar la tabla en vista movil o tablet si no cabe.
    $html .= '<div style="overflow-x:auto;">';

    $html .= '<table style="width:100%; border-collapse: collapse;">';
    $html .= '<thead><tr style="border-bottom: 2px solid #ccc;">';
    $html .= '<th style="padding: 10px;">Producto</th>';
    $html .= '<th style="padding: 10px;">Precio</th>';
    $html .= '<th style="padding: 10px;">Cantidad</th>';
    $html .= '<th style="padding: 10px;">Total</th>';
    $html .= '<th style="padding: 10px;">Acciones</th>';
    $html .= '</tr></thead><tbody id="tabla-pedidos">';

    //A la variable total_general le ponemos valor de 0
    $total_general = 0;

    //Revisamos si el array de pedido de la sesion tieen elementos
    if (!empty($_SESSION['pedido'])) {
        //Para cada producto del array de pedido, le calculamos el precio * cantidad, sumamos al total_general
        foreach ($_SESSION['pedido'] as $item) {
            $precio = isset($item['precio']) ? floatval($item['precio']) : 0;
            $total  = $precio * $item['cantidad'];
            $total_general += $total;

            //Dibujamos una fila con el nombre, el precio formateado en dos decimales, cantidad, total, y boton de eliminar
            $html .= '<tr>';
            $html .= '<td>' . esc_html($item['nombre']) . '</td>';
            $html .= '<td>' . esc_html(number_format($precio, 2)) . ' €</td>';
            $html .= '<td>' . esc_html($item['cantidad']) . '</td>';
            $html .= '<td>' . esc_html(number_format($total, 2)) . ' €</td>';
            $html .= '<td>';
            $html .= '<form method="POST" style="display:inline;">';
            $html .= '<input type="hidden" name="eliminar_id" value="' . esc_attr($item['id']) . '">';
            $html .= '<button type="submit">Eliminar</button>';
            $html .= '</form>';
            $html .= '</td>';
            $html .= '</tr>';
        }

        // Dibujamos la fila de total general del pedido una vez recorrido todo.
        $html .= '<tr>';
        $html .= '<td colspan="3" style="text-align:right; font-weight:bold;">Total:</td>';
        $html .= '<td colspan="2" style="font-weight:bold;">' . esc_html(number_format($total_general, 2)) . ' €</td>';
        $html .= '</tr>';

    } else {
        //En caso de que no haya nada añadido, nos pone que no hay productos añadidos.
        $html .= '<tr><td colspan="5">No hay productos añadidos.</td></tr>';
    }

    $html .= '</tbody></table>';
    $html .= '</div>'; 

    // Formulario final de hacer pedido, este es el que dispara el envio a n8n.
    //Si el carrito esta lleno, generamos un id de pedido usando PED- y el año, el mes, el dia, la hora, minutos y segundos.
    if (!empty($_SESSION['pedido'])) {
        $pedido_id = 'PED-' . date('Ymd-His');
        //Creamos un array con pedido_id y pedido
        $payload = array(
            'pedido_id' => $pedido_id,
            'pedido'    => $_SESSION['pedido'],
        );
        //Lo convertimos en json y pintamos el formulario final con los campos de nombre, numero de mesa y el boton de hacer pedido.
        $html .= '<form method="POST" style="margin-top:15px;">';
        $html .= '<label>Nombre:</label> ';
        $html .= '<input type="text" name="nombre_cliente" required>';
        $html .= '<br><br>';
        $html .= '<label>Mesa (opcional):</label> ';
        $html .= '<input type="number" name="mesa_cliente">';
        $html .= '<br><br>';
        //Aqui se convierte en json con el json_encode
        $html .= '<input type="hidden" name="pedido_json" value="' . esc_attr(json_encode($payload)) . '">';
        $html .= '<button type="submit">Hacer pedido</button>';
        $html .= '</form>';
    }

    return $html;
}
add_shortcode('tabla_pedidos', 'mostrar_tabla_pedidos');