<?php
require_once __DIR__ . '/customersupport_logic.php';
require_once __DIR__ . '/config/session.php';
vd_session_start('office');
vd_require_role(['admin','staff']);
require_once __DIR__ . '/config/db.php';
if (!vdp_support_role($_SESSION['user_id'] ?? null, $_SESSION['role'] ?? '')) {
    header('Location: login.php?scope=office'); exit;
}
$chatCsrf = $_SESSION['chat_csrf'] ?? bin2hex(random_bytes(24));
$_SESSION['chat_csrf'] = $chatCsrf;
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Chat khách hàng | VIET DUC PHARMACY</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#f3f6fb;font-family:system-ui,-apple-system,Segoe UI,sans-serif}.chat-shell{max-width:1400px;margin:24px auto;padding:0 14px}.chat-layout{display:grid;grid-template-columns:340px minmax(0,1fr);gap:16px;height:calc(100vh - 150px);min-height:520px}.pane{background:#fff;border:1px solid #e4e9f2;border-radius:16px;overflow:hidden;box-shadow:0 8px 24px #1831530b}.pane-head{padding:16px;border-bottom:1px solid #edf0f5}.conversation-list{height:calc(100% - 72px);overflow:auto}.conv-item{width:100%;text-align:left;background:#fff;border:0;border-bottom:1px solid #f0f2f7;padding:13px 15px}.conv-item.active,.conv-item:hover{background:#eef5ff}.conv-last{font-size:12px;color:#65748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.chat-messages{height:calc(100% - 140px);overflow:auto;padding:18px;background:#f8faff}.bubble{max-width:78%;margin:8px 0;padding:10px 13px;border-radius:14px;white-space:pre-wrap;overflow-wrap:anywhere}.bubble.visitor{background:#fff;border:1px solid #e1e7f0;margin-right:auto}.bubble.ai{background:#eef3fa;color:#344054;margin-right:auto}.bubble.staff{background:#d8f6e8;margin-left:auto}.bubble.system{background:#fff3cd;margin:8px auto;text-align:center;font-size:12px}.bubble small{display:block;font-size:10px;opacity:.65;margin-top:4px}.chat-compose{padding:12px;border-top:1px solid #edf0f5;display:flex;gap:8px}.mode-chip{font-size:12px}.conv-item .unread{font-size:11px}.empty{color:#728097;text-align:center;padding:60px 12px}@media(max-width:760px){.chat-layout{grid-template-columns:1fr;height:auto}.pane:first-child{height:260px}.pane:last-child{height:65vh}.conversation-list{height:190px}.chat-messages{height:calc(65vh - 140px)}}

/* Giao dien quan ly hoi thoai - chu lon, uu tien yeu cau nhan vien */
body{font-size:16px;background:#eef3f9}
.chat-shell{max-width:1600px;margin:18px auto;padding:0 18px}
.chat-shell h3{font-size:28px;font-weight:800;color:#172b4d}
.chat-layout{grid-template-columns:390px minmax(0,1fr);gap:18px;height:calc(100vh - 135px);min-height:600px}
.pane{border-radius:18px;box-shadow:0 8px 28px rgba(24,49,83,.09)}
.pane-head{padding:19px 20px;font-size:17px}
.pane-head strong{font-size:19px;font-weight:800}
.conversation-list{height:calc(100% - 76px)}
.conv-item{padding:17px 18px;border-bottom:1px solid #e8edf5;transition:background .15s}
.conv-item strong{font-size:17px;color:#172b4d}
.conv-last{font-size:14px;line-height:1.45;margin-top:7px;color:#52627a}
.conv-item small{font-size:12px}
.conv-item .badge{font-size:12px;padding:7px 9px}
.conv-item .unread{font-size:12px}
.conv-item.active{background:#eaf2ff;box-shadow:inset 4px 0 #2563eb}
.conv-item.pending-request{background:#fff1f0;border-left:5px solid #e03131}
.conv-item.pending-request:hover,.conv-item.pending-request.active{background:#ffe3e0}
.pending-label{display:inline-block;margin-top:8px;padding:6px 9px;border-radius:7px;background:#d92d20;color:#fff;font-size:12px;font-weight:900;letter-spacing:.2px}
.chat-messages{height:calc(100% - 145px);padding:24px;background:#f5f8fd}
.bubble{max-width:82%;margin:10px 0;padding:13px 16px;border-radius:15px;font-size:15px;line-height:1.65}
.bubble small{font-size:11px;margin-top:7px}
.bubble.visitor{border:1px solid #d8e2ef}
.bubble.ai{background:#e8eff9}
.bubble.staff{background:#d8f7e7}
.bubble.system{font-size:13px;font-weight:700;padding:12px 18px}
.chat-compose{padding:15px;gap:10px}
.chat-compose input{font-size:15px;padding:12px 14px}
.chat-compose button{font-size:15px;padding:9px 20px}
#activeMeta{font-size:14px!important;margin-top:4px}
#takeOver,#returnBot,#closeChat{font-size:13px;padding:9px 13px;font-weight:700}
#statusMsg{font-size:13px!important}
#refreshList{font-size:13px;padding:8px 12px}
.empty{font-size:15px}
@media(max-width:900px){.chat-layout{grid-template-columns:320px minmax(0,1fr)}}
@media(max-width:760px){.chat-layout{grid-template-columns:1fr;height:auto}.pane:first-child{height:320px}.pane:last-child{height:70vh}.conversation-list{height:245px}.chat-messages{height:calc(70vh - 155px)}.chat-shell h3{font-size:23px}}

</style></head><body><div class="chat-shell">
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3"><div><h3 class="mb-1">Hộp thư tư vấn trực tuyến</h3></div><div class="d-flex gap-2"><a class="btn btn-primary" href="index.php" target="_blank">Xem website</a></div></div>
<div class="chat-layout"><section class="pane"><div class="pane-head d-flex justify-content-between"><strong>Hội thoại</strong><button class="btn btn-sm btn-outline-primary" id="refreshList">Làm mới</button></div><div id="conversationList" class="conversation-list"><div class="empty">Đang tải hội thoại…</div></div></section>
<section class="pane"><div class="pane-head d-flex flex-wrap align-items-center justify-content-between gap-2"><div><strong id="activeTitle">Chọn hội thoại</strong><div id="activeMeta" class="small text-secondary">Tin nhắn mới sẽ xuất hiện tự động</div></div><div class="d-flex flex-wrap gap-2"><button class="btn btn-sm btn-success" id="takeOver" disabled>Nhân viên tiếp nhận</button><button class="btn btn-sm btn-outline-primary" id="returnBot" disabled>Trả lại AI</button><button class="btn btn-sm btn-outline-danger" id="closeChat" disabled>Đóng</button></div></div>
<div id="messages" class="chat-messages"><div class="empty">Chọn một hội thoại ở bên trái để xem tin nhắn.</div></div><form id="replyForm" class="chat-compose"><input id="replyInput" class="form-control" maxlength="3000" placeholder="Nhập phản hồi của nhân viên…" disabled><button class="btn btn-primary" id="sendReply" disabled>Gửi</button></form></section></div>
<div id="statusMsg" class="small text-secondary mt-2">Cập nhật tự động mỗi vài giây.</div></div>
<script>
const csrf = <?= json_encode($chatCsrf) ?>;
const listEl=document.getElementById('conversationList'), msgsEl=document.getElementById('messages');
let activeId=0, lastId=0, activeMode='bot', activeAssigned=null, listCache=[], listBusy=false, messagesBusy=false;
function esc(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
async function api(action,params={},method='GET'){let url='admin_chat_api.php?action='+encodeURIComponent(action);if(method==='GET')url+='&'+new URLSearchParams(params);let opt={method,headers:{'Content-Type':'application/json'}};if(method!=='GET')opt.body=JSON.stringify({...params,csrf});const r=await fetch(url,opt);const raw=await r.text();let d;try{d=JSON.parse(raw);}catch(e){throw new Error('admin_chat_api.php không trả JSON. Kiểm tra lỗi PHP/đường dẫn. '+raw.replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().slice(0,160));}if(!r.ok||!d.ok)throw new Error(d.error||'Lỗi kết nối');return d;}
function modeText(m,assigned){return m==='human'?(assigned?'Nhân viên đang trả lời':'Khách yêu cầu nhân viên tư vấn'):m==='closed'?'Đã đóng':'AI đang trả lời';}
async function loadList(){if(listBusy||document.hidden)return;listBusy=true;try{const d=await api('list');listCache=d.conversations;listEl.innerHTML='';if(!listCache.length){listEl.innerHTML='<div class="empty">Chưa có hội thoại nào. Khi khách nhắn tin, hội thoại sẽ hiện ở đây.</div>';return;}for(const c of listCache){const b=document.createElement('button');b.className='conv-item'+(Number(c.id)===activeId?' active':'')+(c.status==='human'&&!c.assigned_to?' pending-request':'');b.innerHTML='<div class="d-flex justify-content-between gap-2"><strong>Hội thoại #'+esc(c.id)+'</strong><span class="badge '+(c.status==='human'?(c.assigned_to?'text-bg-success':'text-bg-danger'):c.status==='closed'?'text-bg-secondary':'text-bg-primary')+'">'+esc(c.status==='human'?(c.assigned_to?'Nhân viên':'KHÁCH ĐANG CHỜ'):c.status==='closed'?'Đã đóng':'AI')+'</span></div>'+(c.status==='human'&&!c.assigned_to?'<div class="pending-label">● KHÁCH YÊU CẦU NHÂN VIÊN</div>':'')+'<div class="conv-last">'+esc(c.last_message||'Chưa có tin nhắn')+'</div><div class="d-flex justify-content-between mt-1"><small class="text-secondary">'+esc(c.last_message_at||'')+'</small>'+(Number(c.unread)>0?'<span class="badge rounded-pill text-bg-danger unread">'+esc(c.unread)+' mới</span>':'')+'</div>';b.onclick=()=>selectConversation(Number(c.id));listEl.appendChild(b);}}catch(e){document.getElementById('statusMsg').textContent=e.message;}finally{listBusy=false;}}
function addMessage(m){if(Number(m.id)<=lastId)return;const b=document.createElement('div');b.className='bubble '+(m.sender==='visitor'?'visitor':m.sender==='staff'?'staff':m.sender==='system'?'system':'ai');b.innerHTML=esc(m.message)+'<small>'+esc(m.sender==='visitor'?'Khách hàng':m.sender==='staff'?'Nhân viên':m.sender==='system'?'Hệ thống':'AI')+' · '+esc(m.created_at||'')+'</small>';msgsEl.appendChild(b);lastId=Math.max(lastId,Number(m.id));msgsEl.scrollTop=msgsEl.scrollHeight;}
async function selectConversation(id){activeId=id;lastId=0;msgsEl.innerHTML='';document.getElementById('activeTitle').textContent='Hội thoại #'+id;['takeOver','returnBot','closeChat','replyInput','sendReply'].forEach(x=>document.getElementById(x).disabled=false);await pollMessages(true);await loadList();}
async function pollMessages(initial=false){if(!activeId||messagesBusy||document.hidden)return;messagesBusy=true;try{const d=await api('messages',{conversation_id:activeId,after:initial?0:lastId});if(initial){msgsEl.innerHTML='';lastId=0;}for(const m of d.messages)addMessage(m);activeMode=d.mode;activeAssigned=d.assigned_to;document.getElementById('activeMeta').textContent=modeText(activeMode,activeAssigned);document.getElementById('takeOver').disabled=activeMode!=='human'||!!activeAssigned;document.getElementById('returnBot').disabled=activeMode==='bot';}catch(e){document.getElementById('statusMsg').textContent=e.message;}finally{messagesBusy=false;}}
document.getElementById('replyForm').addEventListener('submit',async e=>{e.preventDefault();if(!activeId)return;const input=document.getElementById('replyInput'),message=input.value.trim();if(!message)return;document.getElementById('sendReply').disabled=true;try{await api('reply',{conversation_id:activeId,message},'POST');input.value='';await pollMessages();await loadList();}catch(e){alert(e.message)}finally{document.getElementById('sendReply').disabled=false;input.focus();}});
async function changeMode(mode){if(!activeId)return;try{await api('mode',{conversation_id:activeId,mode},'POST');await pollMessages();await loadList();}catch(e){alert(e.message)}}
document.getElementById('takeOver').onclick=()=>changeMode('human');document.getElementById('returnBot').onclick=()=>changeMode('bot');document.getElementById('closeChat').onclick=()=>changeMode('closed');document.getElementById('refreshList').onclick=loadList;
loadList();setInterval(loadList,8000);setInterval(()=>pollMessages(false),3500);
</script></body></html>
