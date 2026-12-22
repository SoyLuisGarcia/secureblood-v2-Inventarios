<style>
.ia-widget-btn {
    position: fixed;
    bottom: 24px;
    right: 24px;
    width: 58px;
    height: 58px;
    border-radius: 50%;
    background: linear-gradient(135deg, #0284c7, #0369a1);
    color: #fff;
    border: none;
    box-shadow: 0 10px 25px rgba(2, 132, 199, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 9998;
    transition: transform .2s ease;
}
.ia-widget-btn:hover { transform: scale(1.08); }

.ia-chat-box {
    position: fixed;
    bottom: 92px;
    right: 24px;
    width: 360px;
    height: 480px;
    background: #fff;
    border-radius: 24px;
    box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
    border: 1.5px solid #e2e8f0;
    display: none;
    flex-direction: column;
    z-index: 9999;
    overflow: hidden;
    animation: chatIn .25s ease;
}
@keyframes chatIn { from { opacity:0; transform: translateY(15px); } to { opacity:1; transform: translateY(0); } }

.ia-chat-header {
    background: #0f172a;
    color: #fff;
    padding: 16px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.ia-chat-header h4 { margin: 0; font-size: 15px; font-weight: 800; display: flex; align-items: center; gap: 8px; }
.ia-chat-header span { font-size: 11px; opacity: 0.8; font-weight: 600; display: block; }
.ia-chat-close { background: none; border: none; color: #94a3b8; cursor: pointer; }
.ia-chat-close:hover { color: #fff; }

.ia-chat-messages {
    flex: 1;
    padding: 16px;
    overflow-y: auto;
    background: #f8fafc;
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.msg-bubble {
    max-width: 82%;
    padding: 10px 14px;
    border-radius: 16px;
    font-size: 13px;
    line-height: 1.45;
}
.msg-bot { background: #fff; border: 1px solid #e2e8f0; color: #334155; align-self: flex-start; border-bottom-left-radius: 4px; }
.msg-user { background: #c1121f; color: #fff; align-self: flex-end; border-bottom-right-radius: 4px; font-weight: 600; }

.ia-chat-input-area {
    padding: 12px;
    background: #fff;
    border-top: 1px solid #e2e8f0;
    display: flex;
    gap: 8px;
}
.ia-chat-input-area input {
    flex: 1;
    border: 1.5px solid #cbd5e1;
    border-radius: 12px;
    padding: 8px 12px;
    font-size: 13px;
    outline: none;
}
.ia-chat-input-area input:focus { border-color: #0284c7; }
.ia-chat-send {
    background: #0284c7;
    color: #fff;
    border: none;
    border-radius: 12px;
    padding: 0 14px;
    font-weight: 700;
    cursor: pointer;
}
@media(max-width:480px){ .ia-chat-box { width: 90%; right: 5%; bottom: 80px; } }
</style>

<!-- Botón Flotante -->
<button type="button" class="ia-widget-btn" onclick="toggleIaChat()" title="Asistente de Pre-Triaje">
    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
</button>

<!-- Ventana del Chat -->
<div class="ia-chat-box" id="iaChatBox">
    <div class="ia-chat-header">
        <div>
            <h4>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#38bdf8" stroke-width="2.5"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2zm0 18a8 8 0 1 1 8-8 8 8 0 0 1-8 8z"/></svg>
                SecureBlood AI
            </h4>
            <span>Asistente Clínico de Pre-Triaje</span>
        </div>
        <button type="button" class="ia-chat-close" onclick="toggleIaChat()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
    </div>

    <div class="ia-chat-messages" id="iaMessages">
        <div class="msg-bubble msg-bot">
            Hola, soy tu asistente de pre-triaje. ¿Tienes dudas sobre si puedes donar por medicamentos, ayuno o tratamientos recientes?
        </div>
    </div>

    <div class="ia-chat-input-area">
        <input type="text" id="iaInput" placeholder="Ej. Tomé ibuprofeno hoy, ¿puedo donar?" onkeydown="if(event.key==='Enter') enviarConsultaIa()">
        <button type="button" class="ia-chat-send" onclick="enviarConsultaIa()">&rarr;</button>
    </div>
</div>

<script>
function toggleIaChat() {
    var box = document.getElementById("iaChatBox");
    box.style.display = (box.style.display === "flex") ? "none" : "flex";
}

function enviarConsultaIa() {
    var input = document.getElementById("iaInput");
    var txt = input.value.trim();
    if (!txt) return;

    var container = document.getElementById("iaMessages");

    var userDiv = document.createElement("div");
    userDiv.className = "msg-bubble msg-user";
    userDiv.textContent = txt;
    container.appendChild(userDiv);

    input.value = "";
    container.scrollTop = container.scrollHeight;

    fetch("api/chat_ia.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ mensaje: txt })
    })
    .then(r => r.json())
    .then(data => {
        var botDiv = document.createElement("div");
        botDiv.className = "msg-bubble msg-bot";
        botDiv.innerHTML = data.respuesta || "No pude procesar la consulta.";
        container.appendChild(botDiv);
        container.scrollTop = container.scrollHeight;
    })
    .catch(() => {
        var errDiv = document.createElement("div");
        errDiv.className = "msg-bubble msg-bot";
        errDiv.textContent = "Error de conexión con el servicio de IA.";
        container.appendChild(errDiv);
    });
}
</script>