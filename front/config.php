<?php

use GlpiPlugin\Telegram\SecretStore;
use GlpiPlugin\Telegram\AgentRegistry;
use GlpiPlugin\Telegram\ConfigPage;
use GlpiPlugin\Telegram\ReceiverManager;

include('../../../inc/includes.php');

global $DB, $CFG_GLPI;

Session::checkRight('config', UPDATE);

$section = (string) ($_GET['section'] ?? 'home');
if (!in_array($section, ['home', 'notifications', 'queue', 'ad'], true)) {
    $section = 'home';
}

Html::header(__('FML Telegram', 'telegram'), $_SERVER['PHP_SELF'], 'plugins', ConfigPage::class, $section);

function plugin_telegram_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$csrf = Session::getNewCSRFToken();
$tokenConfigured = false;
try {
    $tokenConfigured = SecretStore::getBotToken() !== null;
} catch (Throwable $exception) {
    $tokenConfigured = false;
}

echo '<div class="container-fluid">';
echo '<h2>FML Telegram</h2>';
echo '<p>Administración modular del servicio de mensajería y automatización.</p>';
echo '<nav class="nav nav-tabs mb-3">';
foreach (['home' => 'Inicio', 'notifications' => 'Notificaciones', 'queue' => 'Cola de salida', 'ad' => 'Active Directory'] as $key => $label) {
    echo '<a class="nav-link' . ($section === $key ? ' active' : '') . '" href="config.php?section=' . $key . '">' . plugin_telegram_escape($label) . '</a>';
}
echo '</nav>';
echo '<div id="fml-telegram-home" class="row g-3"' . ($section === 'home' ? '' : ' style="display:none"') . '>';
foreach ([
    ['notifications', 'Centro de notificaciones', 'Bot, destinos y reglas de envío.'],
    ['queue', 'Cola de salida', 'Pendientes, entregas, errores y reintentos.'],
    ['ad', 'Active Directory', 'Agentes, autenticación, autorizaciones y operaciones.'],
] as [$target, $title, $description]) {
    echo '<div class="col-md-4"><a class="card card-body h-100 text-decoration-none" href="config.php?section=' . $target . '"><h3>' . $title . '</h3><p class="mb-0">' . $description . '</p></a></div>';
}
echo '</div>';

echo '<section class="mb-4" data-fml-section="notifications">';
echo '<h3>Configuración del bot</h3>';
echo '<p>Estado del token: <strong>' . ($tokenConfigured ? 'Configurado' : 'No configurado / clave no disponible') . '</strong></p>';
echo '<form method="post" action="config.form.php" class="card card-body">';
echo '<input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '">';
echo '<input type="hidden" name="action" value="save_token">';
echo '<label for="bot_token">Token del bot (BotFather)</label>';
echo '<input class="form-control mb-2" type="password" id="bot_token" name="bot_token" autocomplete="new-password" maxlength="256" placeholder="Pegue el token para guardarlo o reemplazarlo">';
echo '<button class="btn btn-primary" type="submit">Guardar token cifrado</button>';
echo '</form>';
echo '<form method="post" action="config.form.php" class="mt-2">';
echo '<input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '">';
echo '<input type="hidden" name="action" value="test_bot">';
echo '<button class="btn btn-secondary" type="submit" ' . ($tokenConfigured ? '' : 'disabled') . '>Probar conexión con Telegram</button>';
echo '</form>';
$agents = AgentRegistry::listAgents();
$defaultAgentId = AgentRegistry::getDefaultAgentId(false);


echo '<h3>Agentes de Active Directory</h3>';
echo '<p>Cada agente utiliza un identificador único y un secreto HMAC individual cifrado. Los agentes nuevos quedan pendientes hasta su aprobación.</p>';
echo '<form method="post" action="config.form.php" class="card card-body mb-3"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="add_ad_agent"><div class="row g-2">';
echo '<div class="col-md-3"><label>Identificador único</label><input class="form-control" name="agent_id" maxlength="64" pattern="[A-Za-z0-9._-]+" required placeholder="SVRSNGPRTG-LAB"></div>';
echo '<div class="col-md-3"><label>Nombre</label><input class="form-control" name="agent_name" maxlength="120" required placeholder="Agente AD laboratorio"></div>';
echo '<div class="col-md-4"><label>Controlador de dominio</label><input class="form-control" name="domain_controller" maxlength="253" required placeholder="SVRDC01.Songa.local"></div>';
echo '<div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary" type="submit">Registrar agente</button></div></div></form>';
echo '<div class="table-responsive"><table class="table table-hover"><thead><tr><th>Identificador</th><th>Nombre</th><th>DC</th><th>Estado</th><th>Predeterminado</th><th>Diagnóstico del secreto</th><th>Acciones</th></tr></thead><tbody>';
foreach ($agents as $agent) {
 $aid=(string)$agent['agent_id']; $st=(string)$agent['status'];
 $secretDiagnostic = AgentRegistry::getApprovedSecretDiagnostic($aid);
 $secretStatus = $secretDiagnostic['status'] === 'ok' ? 'Recuperable' : $secretDiagnostic['status'];
 echo '<tr><td>'.plugin_telegram_escape($aid).'</td><td>'.plugin_telegram_escape($agent['name']).'</td><td>'.plugin_telegram_escape($agent['domain_controller']).'</td><td>'.plugin_telegram_escape($st).'</td><td>'.($defaultAgentId===$aid?'Sí':'No').'</td><td>'.plugin_telegram_escape($secretStatus).'</td><td><div class="d-flex flex-wrap gap-1">';
 if($st==='pending') echo '<form method="post" action="config.form.php"><input type="hidden" name="_glpi_csrf_token" value="'.plugin_telegram_escape($csrf).'"><input type="hidden" name="action" value="approve_ad_agent"><input type="hidden" name="agent_id" value="'.plugin_telegram_escape($aid).'"><button class="btn btn-sm btn-success" type="submit">Aprobar</button></form>';
 if($st!=='revoked') {
  echo '<form method="post" action="config.form.php"><input type="hidden" name="_glpi_csrf_token" value="'.plugin_telegram_escape($csrf).'"><input type="hidden" name="action" value="revoke_ad_agent"><input type="hidden" name="agent_id" value="'.plugin_telegram_escape($aid).'"><button class="btn btn-sm btn-danger" type="submit">Revocar</button></form>';
  echo '<form method="post" action="config.form.php"><input type="hidden" name="_glpi_csrf_token" value="'.plugin_telegram_escape($csrf).'"><input type="hidden" name="action" value="set_default_ad_agent"><input type="hidden" name="agent_id" value="'.plugin_telegram_escape($aid).'"><button class="btn btn-sm btn-secondary" type="submit">Usar por defecto</button></form>';
 }
 echo '<form method="post" action="config.form.php" onsubmit="return confirm(\'¿Eliminar definitivamente este agente y su secreto cifrado? Las solicitudes y auditorías históricas se conservarán.\')"><input type="hidden" name="_glpi_csrf_token" value="'.plugin_telegram_escape($csrf).'"><input type="hidden" name="action" value="delete_ad_agent"><input type="hidden" name="agent_id" value="'.plugin_telegram_escape($aid).'"><button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button></form>';
 echo '</div></td></tr>';
}
if($agents===[]) echo '<tr><td colspan="7">No hay agentes registrados.</td></tr>';
echo '</tbody></table></div></section>';

echo '<section class="mb-4" data-fml-section="notifications">';
echo '<h3>Destinos Telegram</h3>';
echo '<form method="post" action="config.form.php" class="card card-body mb-3" id="telegram_add_destination_form">';
echo '<input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '">';
echo '<input type="hidden" name="action" value="add_destination">';
echo '<div class="row g-2">';
echo '<div class="col-md-2"><label>Nombre</label><input class="form-control" id="telegram_destination_name" name="name" maxlength="120" required></div>';
echo '<div class="col-md-2"><label>Alias único</label><input class="form-control" id="telegram_destination_alias" name="alias" maxlength="120" pattern="[A-Za-z0-9_-]+" required></div>';
echo '<div class="col-md-2"><label>Chat ID</label><input class="form-control" name="chat_id" maxlength="64" required></div>';
echo '<div class="col-md-3"><label>Usuario GLPI (opcional)</label>';
User::dropdown([
    'name'                 => 'users_id',
    'value'                => 0,
    'right'                => 'all',
    'display_emptychoice'  => true,
    'emptylabel'           => 'Sin asociación',
]);
echo '</div>';
echo '<div class="col-md-2"><label>Tipo</label><select class="form-select" name="chat_type"><option value="private">Privado</option><option value="group">Grupo</option><option value="supergroup">Supergrupo</option><option value="channel">Canal</option></select></div>';
echo '<div class="col-md-1 d-flex align-items-end"><button class="btn btn-primary" type="submit">Agregar</button></div>';
echo '</div></form>';
echo '<small class="text-muted d-block mt-2">Al seleccionar un usuario GLPI se completan el nombre y el alias con sus datos. Si selecciona "Sin asociación", puede registrar manualmente un grupo o usuario externo.</small>';
echo '<script>
(function () {
    const fillDestinationUser = async function (select) {
        const form = select.closest("#telegram_add_destination_form");
        if (!form) return;
        const nameInput = form.querySelector("input[name=name]");
        const aliasInput = form.querySelector("input[name=alias]");
        if (!nameInput || !aliasInput) return;
        const userId = select.value;
        if (!userId || userId === "0") {
            nameInput.value = "";
            aliasInput.value = "";
            nameInput.readOnly = false;
            aliasInput.readOnly = false;
            return;
        }
        nameInput.readOnly = true;
        aliasInput.readOnly = true;
        try {
            const endpoint = ' . json_encode(rtrim((string) $CFG_GLPI['root_doc'], '/') . '/plugins/telegram/front/user-info.php') . ';
            const response = await fetch(endpoint + "?users_id=" + encodeURIComponent(userId), {
                credentials: "same-origin",
                headers: {"Accept": "application/json"}
            });
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.error || "No se pudieron consultar los datos del usuario.");
            nameInput.value = data.name;
            aliasInput.value = data.alias;
            nameInput.dispatchEvent(new Event("input", {bubbles: true}));
            aliasInput.dispatchEvent(new Event("input", {bubbles: true}));
        } catch (error) {
            nameInput.readOnly = false;
            aliasInput.readOnly = false;
            window.alert(error.message || "No se pudieron completar los datos del usuario GLPI.");
        }
    };
    document.addEventListener("change", function (event) {
        const select = event.target.closest("select[name=users_id]");
        if (select && select.closest("#telegram_add_destination_form")) {
            fillDestinationUser(select);
        }
    });
    if (window.jQuery) {
        window.jQuery(document).on("select2:select", "#telegram_add_destination_form select[name=users_id]", function () {
            fillDestinationUser(this);
        });
    }
})();
</script>';

$destinations = $DB->doQuery(
    'SELECT d.id, d.name, d.alias, d.chat_id, d.chat_type, d.is_active, d.users_id,
            u.name AS glpi_login, u.firstname, u.realname
     FROM glpi_plugin_telegram_destinations d
     LEFT JOIN glpi_users u ON u.id = d.users_id
     ORDER BY d.name'
);
echo '<div class="table-responsive"><table class="table table-hover"><thead><tr><th>Nombre</th><th>Alias</th><th>Chat ID</th><th>Usuario GLPI</th><th>Tipo</th><th>Estado</th><th>Acción</th></tr></thead><tbody>';
if ($destinations) {
    while ($destination = $DB->fetchAssoc($destinations)) {
         $linkedUser = trim((string) ($destination['firstname'] ?? '') . ' ' . (string) ($destination['realname'] ?? ''));
        if ($linkedUser === '') {
            $linkedUser = (string) ($destination['glpi_login'] ?? '');
        }
        echo '<tr><td>' . plugin_telegram_escape($destination['name']) . '</td><td>' . plugin_telegram_escape($destination['alias']) . '</td><td>' . plugin_telegram_escape($destination['chat_id']) . '</td><td>' . plugin_telegram_escape($linkedUser) . '</td><td>' . plugin_telegram_escape($destination['chat_type']) . '</td><td>' . ((int) $destination['is_active'] === 1 ? 'Activo' : 'Inactivo') . '</td><td>';
        echo '<details><summary>Editar</summary><form method="post" action="config.form.php" class="card card-body mt-2">';
        echo '<input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="update_destination"><input type="hidden" name="id" value="' . (int) $destination['id'] . '">';
        echo '<label>Nombre</label><input class="form-control mb-1" name="name" maxlength="120" required value="' . plugin_telegram_escape($destination['name']) . '">';
        echo '<label>Chat ID / @canal</label><input class="form-control mb-1" name="chat_id" maxlength="64" required value="' . plugin_telegram_escape($destination['chat_id']) . '">';
        echo '<label>Usuario GLPI (opcional)</label>';
        User::dropdown([
            'name'                 => 'users_id',
            'value'                => (int) ($destination['users_id'] ?? 0),
            'right'                => 'all',
            'display_emptychoice'  => true,
            'emptylabel'           => 'Sin asociación',
        ]);
        echo '<label>Tipo</label><select class="form-select mb-2" name="chat_type">';
        foreach (['private' => 'Privado', 'group' => 'Grupo', 'supergroup' => 'Supergrupo', 'channel' => 'Canal'] as $type => $label) {
            echo '<option value="' . $type . '"' . ($destination['chat_type'] === $type ? ' selected' : '') . '>' . $label . '</option>';
        }
        echo '</select><button class="btn btn-sm btn-primary" type="submit">Guardar cambios</button></form></details>';
        if ($tokenConfigured && (int) $destination['is_active'] === 1) {
            echo '<form method="post" action="config.form.php" class="d-inline"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="test_destination"><input type="hidden" name="id" value="' . (int) $destination['id'] . '"><button class="btn btn-sm btn-outline-primary" type="submit">Probar</button></form> ';
        }
        echo '<form method="post" action="config.form.php" class="d-inline"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="toggle_destination"><input type="hidden" name="id" value="' . (int) $destination['id'] . '"><button class="btn btn-sm btn-outline-secondary" type="submit">' . ((int) $destination['is_active'] === 1 ? 'Desactivar' : 'Activar') . '</button></form><form method="post" action="config.form.php" class="d-inline" onsubmit="return confirm(\'¿Eliminar este destino y todas sus reglas? El historial se conservará.\')"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="delete_destination"><input type="hidden" name="id" value="' . (int) $destination['id'] . '"><button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button></form></td></tr>';
    }
}
echo '</tbody></table></div></section>';

echo '<section class="mb-4" data-fml-section="ad">';
echo '<section class="mb-4" data-fml-section="ad">';
$receiverStatus = ReceiverManager::status();
$receiverLinux = PHP_OS_FAMILY === 'Linux';
$receiverEnabled = $receiverLinux ? ReceiverManager::isEnabled() : ($receiverStatus === 'running');
if ($receiverStatus === 'running') {
    $receiverLabel = 'En ejecución';
} elseif ($receiverLinux && $receiverEnabled) {
    $receiverLabel = 'Habilitado; esperando inicio o recuperación automática';
} else {
    $receiverLabel = $receiverStatus === 'unsupported' ? 'No compatible' : 'Detenido';
}
$startDisabled = $receiverStatus === 'running' || ($receiverLinux && $receiverEnabled);
$stopDisabled = $receiverStatus !== 'running' && (!$receiverLinux || !$receiverEnabled);
echo '<div class="card card-body mt-3"><h4>Receptor de comandos Telegram</h4>';
echo '<p>Estado: <strong>' . plugin_telegram_escape($receiverLabel) . '</strong></p>';
if ($receiverLinux) {
    echo '<p class="text-muted">La recuperación automática se ejecuta desde el cron externo de GLPI cada minuto. Detener deshabilita también la recuperación.</p>';
}
echo '<div class="d-flex flex-wrap gap-2">';
foreach ([
    ['receiver_start', 'Iniciar', 'btn-success', $startDisabled],
    ['receiver_stop', 'Detener', 'btn-danger', $stopDisabled],
    ['receiver_status', 'Estado', 'btn-secondary', false],
] as [$receiverAction, $receiverText, $receiverClass, $disabled]) {
    echo '<form method="post" action="config.form.php">';
    echo '<input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '">';
    echo '<input type="hidden" name="action" value="' . $receiverAction . '">';
    echo '<input type="hidden" name="return_section" value="ad">';
    echo '<button class="btn ' . $receiverClass . '" type="submit"' . ($disabled ? ' disabled' : '') . '>' . $receiverText . '</button>';
    echo '</form>';
}
echo '</div></div></section>';
echo '<h3>Permisos de Active Directory</h3>';
echo '<p class="text-muted">Autorice usuarios GLPI individualmente. Solo se aceptan chats privados vinculados al mismo usuario GLPI. Desbloquear siempre exige confirmación en Telegram.</p>';
echo '<form method="post" action="config.form.php" class="card card-body mb-3">';
echo '<input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '">';
echo '<input type="hidden" name="action" value="save_ad_authorization">';
echo '<div class="row g-2 align-items-end">';
echo '<div class="col-md-5"><label>Usuario GLPI</label>';
User::dropdown(['name' => 'users_id', 'value' => 0, 'right' => 'all', 'display_emptychoice' => false]);
echo '</div>';
echo '<div class="col-md-2"><label><input type="checkbox" name="can_view" value="1"> Consultar estado</label></div>';
echo '<div class="col-md-2"><label><input type="checkbox" name="can_unlock" value="1"> Desbloquear cuentas</label></div>';
echo '<div class="col-md-3"><button class="btn btn-primary" type="submit">Guardar autorización</button></div>';
echo '</div></form>';

$adAuthorizations = $DB->doQuery(
    "SELECT a.users_id, a.can_view, a.can_unlock, a.is_active,
            u.name, u.firstname, u.realname
     FROM glpi_plugin_telegram_ad_authorizations a
     INNER JOIN glpi_users u ON u.id = a.users_id
     ORDER BY u.name"
);
echo '<div class="table-responsive"><table class="table table-hover"><thead><tr><th>Usuario GLPI</th><th>Consultar estado</th><th>Desbloquear</th><th>Estado</th><th>Acción</th></tr></thead><tbody>';
if ($adAuthorizations) {
    while ($authorization = $DB->fetchAssoc($adAuthorizations)) {
        $displayName = trim((string) $authorization['firstname'] . ' ' . (string) $authorization['realname']);
        if ($displayName === '') $displayName = (string) $authorization['name'];
        echo '<tr><td>' . plugin_telegram_escape($displayName) . ' (' . plugin_telegram_escape($authorization['name']) . ')</td>';
        echo '<td>' . ((int) $authorization['can_view'] === 1 ? 'Sí' : 'No') . '</td>';
        echo '<td>' . ((int) $authorization['can_unlock'] === 1 ? 'Sí' : 'No') . '</td>';
        echo '<td>' . ((int) $authorization['is_active'] === 1 ? 'Activo' : 'Inactivo') . '</td><td>';
        echo '<form method="post" action="config.form.php" class="d-inline-flex gap-2 align-items-center">';
        echo '<input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '">';
        echo '<input type="hidden" name="action" value="save_ad_authorization">';
        echo '<input type="hidden" name="is_active_present" value="1">';
        echo '<input type="hidden" name="users_id" value="' . (int) $authorization['users_id'] . '">';
        echo '<label><input type="checkbox" name="can_view" value="1"' . ((int) $authorization['can_view'] === 1 ? ' checked' : '') . '> Consultar</label>';
        echo '<label><input type="checkbox" name="can_unlock" value="1"' . ((int) $authorization['can_unlock'] === 1 ? ' checked' : '') . '> Desbloquear</label>';
        echo '<label><input type="checkbox" name="is_active" value="1"' . ((int) $authorization['is_active'] === 1 ? ' checked' : '') . '> Activo</label>';
        echo '<button class="btn btn-sm btn-outline-primary" type="submit">Guardar</button></form><form method="post" action="config.form.php" class="d-inline" onsubmit="return confirm(\'¿Eliminar esta autorización de Active Directory?\')"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="delete_ad_authorization"><input type="hidden" name="users_id" value="' . (int) $authorization['users_id'] . '"><button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button></form></td></tr>';
    }
}
echo '</tbody></table></div></section>';

echo '<section class="mb-4" data-fml-section="ad">';
echo '<h3>Solicitudes de Active Directory</h3>';
echo '<p class="text-muted">Últimas 100 solicitudes. Esta vista es de seguimiento; no permite ejecutar ni repetir desbloqueos manualmente.</p>';
$adRequests = $DB->doQuery(
    "SELECT r.id, r.date_creation, r.operation, r.sam_account_name, r.status,
            r.target_agent_id, r.agent_id, r.attempts, r.result_code, r.result_message,
            u.name AS requester
     FROM glpi_plugin_telegram_ad_requests r
     LEFT JOIN glpi_users u ON u.id = r.requested_by_users_id
     ORDER BY r.id DESC LIMIT 100"
);
echo '<div class="table-responsive"><table class="table table-sm table-hover"><thead><tr><th>Fecha</th><th>Operación</th><th>Cuenta</th><th>Solicitante GLPI</th><th>Estado</th><th>Agente destino</th><th>Agente ejecutor</th><th>Intentos</th><th>Resultado</th><th>Detalle</th></tr></thead><tbody>';
if ($adRequests) {
    while ($request = $DB->fetchAssoc($adRequests)) {
        echo '<tr><td>' . plugin_telegram_escape($request['date_creation']) . '</td>';
        echo '<td>' . plugin_telegram_escape($request['operation']) . '</td>';
        echo '<td>' . plugin_telegram_escape($request['sam_account_name']) . '</td>';
        echo '<td>' . plugin_telegram_escape($request['requester'] ?? '') . '</td>';
        echo '<td>' . plugin_telegram_escape($request['status']) . '</td>';
        echo '<td>' . plugin_telegram_escape($request['target_agent_id'] ?? '') . '</td>';
        echo '<td>' . plugin_telegram_escape($request['agent_id'] ?? '') . '</td>';
        echo '<td>' . (int) $request['attempts'] . '</td>';
        echo '<td>' . plugin_telegram_escape($request['result_code'] ?? '') . '</td>';
        echo '<td>' . plugin_telegram_escape($request['result_message'] ?? '') . '</td></tr>';
    }
}
echo '</tbody></table></div></section>';

echo '<section class="mb-4" data-fml-section="ad">';
echo '<h3>Auditoría de Active Directory</h3>';
$adAudit = $DB->doQuery(
    "SELECT id, request_id, actor_type, actor_id, event, details, date_creation
     FROM glpi_plugin_telegram_ad_audit
     ORDER BY id DESC LIMIT 100"
);
echo '<div class="table-responsive"><table class="table table-sm table-hover"><thead><tr><th>Fecha</th><th>Solicitud</th><th>Actor</th><th>Identificador</th><th>Evento</th><th>Detalle</th></tr></thead><tbody>';
if ($adAudit) {
    while ($audit = $DB->fetchAssoc($adAudit)) {
        echo '<tr><td>' . plugin_telegram_escape($audit['date_creation']) . '</td>';
        echo '<td>' . (int) $audit['request_id'] . '</td>';
        echo '<td>' . plugin_telegram_escape($audit['actor_type']) . '</td>';
        echo '<td>' . plugin_telegram_escape($audit['actor_id'] ?? '') . '</td>';
        echo '<td>' . plugin_telegram_escape($audit['event']) . '</td>';
        echo '<td>' . plugin_telegram_escape($audit['details'] ?? '') . '</td></tr>';
    }
}
echo '</tbody></table></div></section>';

echo '<section class="mb-4" data-fml-section="notifications">';
echo '<h3>Reglas de notificación</h3>';
echo '<p class="text-muted">Seleccione el módulo, el evento y el destino. Los eventos de GLPI se presentan con nombres comprensibles; los plugins externos pueden registrar sus propios códigos.</p>';
echo '<div class="alert alert-info"><strong>Ticket asignado (todos):</strong> envía una notificación por cada asignación a todos los destinos suscritos, incluidos privados y grupos. <strong>Ticket asignado al usuario vinculado:</strong> envía solo al Telegram privado asociado al técnico al que se asignó el ticket. El técnico asignado también recibe su aviso directo.</div>';
echo '<form method="post" action="config.form.php" class="card card-body mb-3">';
echo '<input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '">';
echo '<input type="hidden" name="action" value="add_subscription">';
echo '<div class="row g-2">';
echo '<div class="col-md-3"><label>Módulo / Origen</label><select class="form-select" name="source_mode" id="telegram_source_mode"><option value="glpi">GLPI</option><option value="custom">Otro plugin</option></select></div>';
echo '<div class="col-md-3" id="telegram_custom_source_wrap" style="display:none"><label>Identificador del plugin</label><input class="form-control" name="source_custom" maxlength="80" placeholder="mi_plugin"></div>';
echo '<div class="col-md-3"><label>Evento</label><select class="form-select" name="event_mode" id="telegram_event_mode">';
$eventOptions = [
    'ticket.created' => 'Ticket creado',
    'ticket.assigned' => 'Ticket asignado (todos)',
    'ticket.assigned.to_user' => 'Ticket asignado al usuario vinculado',
    'ticket.status_changed' => 'Cambio de estado',
    'ticket.priority_changed' => 'Cambio de prioridad',
    'ticket.sla_changed' => 'Cambio de SLA',
    'ticket.sla_due' => 'SLA próximo a vencer',
    'ticket.sla_overdue' => 'SLA vencido',
    'inventory.received' => 'Inventario recibido',
];
foreach ($eventOptions as $eventCode => $eventLabel) {
    echo '<option value="' . plugin_telegram_escape($eventCode) . '">' . plugin_telegram_escape($eventLabel) . '</option>';
}
echo '<option value="custom">Evento de otro plugin</option><option value="*">Todos los eventos del plugin (*)</option></select></div>';
echo '<div class="col-md-3" id="telegram_custom_event_wrap" style="display:none"><label>Código del evento</label><input class="form-control" name="event_custom" maxlength="120" placeholder="hardware.changed"></div>';
echo '<div class="col-md-3"><label>Destino</label><select class="form-select" name="destination_id" required><option value="">Seleccione...</option>';
$destinations = $DB->doQuery('SELECT id, name, alias FROM glpi_plugin_telegram_destinations WHERE is_active = 1 ORDER BY name');
if ($destinations) {
    while ($destination = $DB->fetchAssoc($destinations)) {
        echo '<option value="' . (int) $destination['id'] . '">' . plugin_telegram_escape($destination['name']) . ' (' . plugin_telegram_escape($destination['alias']) . ')</option>';
    }
}
echo '</select></div><div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary" type="submit">Crear regla</button></div>';
echo '</div></form>';
echo '<script>
document.addEventListener("DOMContentLoaded", function () {
    const sourceMode = document.getElementById("telegram_source_mode");
    const eventMode = document.getElementById("telegram_event_mode");
    const sourceWrap = document.getElementById("telegram_custom_source_wrap");
    const eventWrap = document.getElementById("telegram_custom_event_wrap");
    const updateFields = function () {
        sourceWrap.style.display = sourceMode.value === "custom" ? "" : "none";
        eventWrap.style.display = eventMode.value === "custom" ? "" : "none";
        const wildcardOption = Array.from(eventMode.options).find(option => option.value === String.fromCharCode(42));
        if (wildcardOption) {
            wildcardOption.disabled = sourceMode.value !== "custom";
            if (wildcardOption.disabled && eventMode.value === "*") {
                eventMode.value = "ticket.created";
            }
        }
    };
    sourceMode.addEventListener("change", updateFields);
    eventMode.addEventListener("change", updateFields);
    updateFields();
});
</script>';

$subscriptions = $DB->doQuery(
    'SELECT s.id, s.`source`, s.`event`, d.name AS destination_name, s.is_active
     FROM glpi_plugin_telegram_subscriptions s
     INNER JOIN glpi_plugin_telegram_destinations d ON d.id = s.destination_id
     ORDER BY s.`source`, s.`event`, d.name'
);
echo '<div class="table-responsive"><table class="table table-hover"><thead><tr><th>Origen</th><th>Evento</th><th>Destino</th><th>Estado</th><th>Acción</th></tr></thead><tbody>';
if ($subscriptions) {
    while ($subscription = $DB->fetchAssoc($subscriptions)) {
        echo '<tr><td>' . plugin_telegram_escape($subscription['source']) . '</td><td>' . plugin_telegram_escape($subscription['event']) . '</td><td>' . plugin_telegram_escape($subscription['destination_name']) . '</td><td>' . ((int) $subscription['is_active'] === 1 ? 'Activa' : 'Inactiva') . '</td><td>';
        echo '<form method="post" action="config.form.php"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="toggle_subscription"><input type="hidden" name="id" value="' . (int) $subscription['id'] . '"><button class="btn btn-sm btn-outline-secondary" type="submit">' . ((int) $subscription['is_active'] === 1 ? 'Desactivar' : 'Activar') . '</button></form><form method="post" action="config.form.php" class="d-inline" onsubmit="return confirm(\'¿Eliminar definitivamente esta regla?\')"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="delete_subscription"><input type="hidden" name="id" value="' . (int) $subscription['id'] . '"><button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button></form></td></tr>';
    }
}
echo '</tbody></table></div></section>';

echo '<section class="mb-4" data-fml-section="queue">';
echo '<h3>Historial de entregas</h3>';
$historyPage = max(1, (int) ($_GET['history_page'] ?? 1));
$historyPerPage = 50;
$historyStatus = (string) ($_GET['history_status'] ?? '');
$historySource = trim((string) ($_GET['history_source'] ?? ''));
$allowedStatuses = ['pending', 'processing', 'retry', 'sent', 'failed'];
if (!in_array($historyStatus, $allowedStatuses, true)) {
    $historyStatus = '';
}
$historyWhere = [];
if ($historyStatus !== '') {
    $historyWhere[] = "status = '" . $DB->escape($historyStatus) . "'";
}
if ($historySource !== '') {
    $historyWhere[] = "`source` = '" . $DB->escape(substr($historySource, 0, 80)) . "'";
    $historySource = substr($historySource, 0, 80);
}
$historyWhereSql = $historyWhere === [] ? '' : ' WHERE ' . implode(' AND ', $historyWhere);
$countResult = $DB->doQuery('SELECT COUNT(*) AS total FROM glpi_plugin_telegram_queue' . $historyWhereSql);
$countRow = $countResult ? $DB->fetchAssoc($countResult) : ['total' => 0];
$historyTotal = (int) ($countRow['total'] ?? 0);
$historyPages = max(1, (int) ceil($historyTotal / $historyPerPage));
$historyPage = min($historyPage, $historyPages);
$historyOffset = ($historyPage - 1) * $historyPerPage;
echo '<form method="get" class="row g-2 mb-3">';
echo '<div class="col-md-3"><label>Estado</label><select class="form-select" name="history_status"><option value="">Todos</option>';
foreach ($allowedStatuses as $statusOption) {
    echo '<option value="' . $statusOption . '"' . ($historyStatus === $statusOption ? ' selected' : '') . '>' . $statusOption . '</option>';
}
echo '</select></div><div class="col-md-4"><label>Origen</label><input class="form-control" name="history_source" maxlength="80" value="' . plugin_telegram_escape($historySource) . '"></div><div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary" type="submit">Filtrar</button></div></form>';
$history = $DB->doQuery(
    'SELECT q.id, q.date_creation, q.date_sent, q.`source`, q.`event`, q.subject, q.chat_id,
            q.status, q.attempts, q.last_error,
            (SELECT COUNT(*) FROM glpi_plugin_telegram_delivery_logs l WHERE l.queue_id = q.id AND l.result_status IN (\'retry\', \'failed\')) AS delivery_count
     FROM glpi_plugin_telegram_queue q' . $historyWhereSql . '
     ORDER BY q.id DESC LIMIT ' . $historyPerPage . ' OFFSET ' . $historyOffset
);
echo '<p class="text-muted">Registros: ' . $historyTotal . ' · Página ' . $historyPage . ' de ' . $historyPages . '</p>';
echo '<div class="table-responsive"><table class="table table-sm table-hover"><thead><tr><th>ID</th><th>Creada</th><th>Origen</th><th>Evento</th><th>Asunto</th><th>Destino</th><th>Estado</th><th>Intentos</th><th>Fallos</th><th>Último error</th><th>Acción</th></tr></thead><tbody>';
if ($history) {
    while ($entry = $DB->fetchAssoc($history)) {
        echo '<tr><td>' . (int) $entry['id'] . '</td><td>' . plugin_telegram_escape($entry['date_creation']) . '</td><td>' . plugin_telegram_escape($entry['source']) . '</td><td>' . plugin_telegram_escape($entry['event']) . '</td><td>' . plugin_telegram_escape($entry['subject']) . '</td><td>' . plugin_telegram_escape($entry['chat_id']) . '</td><td>' . plugin_telegram_escape($entry['status']) . '</td><td>' . (int) $entry['attempts'] . '</td><td>' . (int) $entry['delivery_count'] . '</td><td>' . plugin_telegram_escape($entry['last_error']) . '</td><td>';
        if (in_array($entry['status'], ['failed', 'retry'], true)) {
            echo '<form method="post" action="config.form.php"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="retry_queue"><input type="hidden" name="id" value="' . (int) $entry['id'] . '"><button class="btn btn-sm btn-outline-primary" type="submit">Reintentar</button></form>';
        }
        if (in_array($entry['status'], ['sent', 'failed'], true)) {
            echo '<form method="post" action="config.form.php" class="d-inline" onsubmit="return confirm(\'¿Eliminar esta notificación y sus intentos registrados?\')"><input type="hidden" name="_glpi_csrf_token" value="' . plugin_telegram_escape($csrf) . '"><input type="hidden" name="action" value="delete_queue"><input type="hidden" name="id" value="' . (int) $entry['id'] . '"><button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button></form>';
        }
        echo '</td></tr>';
    }
}
echo '</tbody></table></div>';
if ($historyPages > 1) {
    echo '<nav aria-label="Paginación del historial"><ul class="pagination">';
    if ($historyPage > 1) {
        echo '<li class="page-item"><a class="page-link" href="?history_page=' . ($historyPage - 1) . '&history_status=' . rawurlencode($historyStatus) . '&history_source=' . rawurlencode($historySource) . '">Anterior</a></li>';
    }
    if ($historyPage < $historyPages) {
        echo '<li class="page-item"><a class="page-link" href="?history_page=' . ($historyPage + 1) . '&history_status=' . rawurlencode($historyStatus) . '&history_source=' . rawurlencode($historySource) . '">Siguiente</a></li>';
    }
    echo '</ul></nav>';
}
echo '</section>';

echo '<section class="mb-4" data-fml-section="queue">';
echo '<h3>Detalle de intentos recientes</h3>';
$attempts = $DB->doQuery(
    'SELECT l.id, l.queue_id, l.attempt_number, l.result_status, l.telegram_message_id,
            l.error_message, l.date_creation, q.subject, q.`source`, q.`event`
     FROM glpi_plugin_telegram_delivery_logs l
     INNER JOIN glpi_plugin_telegram_queue q ON q.id = l.queue_id
     ORDER BY l.id DESC LIMIT 100'
);
echo '<div class="table-responsive"><table class="table table-sm table-hover"><thead><tr><th>Fecha</th><th>Cola</th><th>Origen</th><th>Evento</th><th>Asunto</th><th>Intento</th><th>Resultado</th><th>Telegram ID</th><th>Error</th></tr></thead><tbody>';
if ($attempts) {
    while ($attempt = $DB->fetchAssoc($attempts)) {
        echo '<tr><td>' . plugin_telegram_escape($attempt['date_creation']) . '</td><td>' . (int) $attempt['queue_id'] . '</td><td>' . plugin_telegram_escape($attempt['source']) . '</td><td>' . plugin_telegram_escape($attempt['event']) . '</td><td>' . plugin_telegram_escape($attempt['subject']) . '</td><td>' . (int) $attempt['attempt_number'] . '</td><td>' . plugin_telegram_escape($attempt['result_status']) . '</td><td>' . plugin_telegram_escape($attempt['telegram_message_id']) . '</td><td>' . plugin_telegram_escape($attempt['error_message']) . '</td></tr>';
    }
}
echo '</tbody></table></div></section>';

echo '<p class="alert alert-info">La entrega se realiza mediante la tarea automática de GLPI. Configure el modo cron del sistema para una ejecución regular.</p>';
echo '</div>';
echo '<script>document.querySelectorAll("[data-fml-section]").forEach(function (section) { section.style.display = section.dataset.fmlSection === ' . json_encode($section) . ' ? "" : "none"; });</script>';

Html::footer();
