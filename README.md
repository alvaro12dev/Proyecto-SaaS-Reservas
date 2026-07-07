# SaaS de reservas

Proyecto final desarrollado en PHP, MySQL y JavaScript para gestionar reservas en negocios de servicios. La idea es cubrir el flujo completo: registro de usuarios, panel para propietarios, reserva de citas por parte de clientes, administracion global y planes premium con Stripe.

El proyecto esta pensado como una base funcional de SaaS, no como una simple maqueta. Incluye endpoints PHP, estructura de base de datos, sesiones, validaciones, paneles separados por rol y configuracion mediante variables de entorno.

## Funcionalidades principales

- Registro e inicio de sesion de usuarios.
- Roles de cliente, propietario y administrador.
- Panel de propietario para gestionar negocios, servicios, disponibilidad y citas.
- Panel de cliente para consultar y gestionar reservas.
- Panel de administracion global para revisar usuarios, negocios y actividad general.
- Sistema de disponibilidad por negocio y horarios.
- Envio de correos con PHPMailer.
- Planes free y premium con integracion de Stripe Checkout.
- Estadisticas y funciones bloqueadas segun suscripcion.
- Subida de imagenes para negocios y avatares.

## Tecnologias utilizadas

- PHP
- MySQL
- JavaScript
- HTML y CSS
- Bootstrap
- PHPMailer
- Stripe PHP SDK
- Composer

## Estructura del proyecto

```text
api/        Endpoints de autenticacion, clientes, propietarios, catalogo y pagos
config/     Conexion a base de datos, rutas, correo y carga de variables de entorno
libs/       Librerias incluidas manualmente
models/     Funciones reutilizables de negocio
public/     Pantallas, estilos y JavaScript del panel
sql/        Script principal de base de datos
```

## Instalacion en local

1. Clonar el repositorio:

```bash
git clone https://github.com/alvaro12dev/Proyecto-SaaS-Reservas.git
cd Proyecto-SaaS-Reservas
```

2. Instalar dependencias:

```bash
composer install
```

3. Crear el archivo de entorno:

```bash
copy .env.example .env
```

4. Editar `.env` con los datos locales:

```env
DB_HOST=localhost
DB_USER=root
DB_PASSWORD=
DB_NAME=citas_db

MAIL_USERNAME=tu_correo@gmail.com
MAIL_PASSWORD=tu_password_de_aplicacion

STRIPE_SECRET_KEY=tu_clave_secreta_de_stripe
STRIPE_WEBHOOK_SECRET=tu_secreto_webhook_de_stripe
```

5. Importar la base de datos:

```bash
mysql -u root -p < sql/base_datos.sql
```

6. Abrir el proyecto desde XAMPP o el servidor local configurado.

Ruta habitual en XAMPP:

```text
http://localhost/ProyectoSaaS/public/
```

## Seguridad y configuracion

Las claves reales no se incluyen en el repositorio. El archivo `.env` esta ignorado por Git y cada instalacion debe crear el suyo a partir de `.env.example`.

Tambien se excluyen del repositorio las carpetas generadas o locales, como `vendor/`, `public/uploads/` y archivos de sesion.

## Aprendizajes aplicados

En este proyecto he trabajado una estructura completa de aplicacion web con PHP: separacion entre vistas, endpoints, modelos y configuracion; uso de sesiones; validaciones en cliente y servidor; consultas preparadas; gestion de roles; integracion con servicios externos y organizacion de un proyecto listo para subirse a GitHub sin exponer credenciales.

## Estado del proyecto

El proyecto esta orientado a entorno local y presentacion academica. La base principal esta implementada, aunque todavia se podria mejorar con tests automatizados, migraciones versionadas y un despliegue preparado para produccion.
