<?php
require __DIR__.'/../../../includes/bootstrap.php';
require __DIR__.'/../../../includes/auth.php';
require_once __DIR__.'/../../../includes/menu_manager.php';
require_once __DIR__.'/../../../website/includes/helpers.php';
ensure_menu_manager_defaults($pdo);
$id=(int)($_GET['menu_id']??0);$stmt=$pdo->prepare('SELECT * FROM menus WHERE menu_id=?');$stmt->execute([$id]);$menu=$stmt->fetch(PDO::FETCH_ASSOC);
if(!$menu)redirect('/admin/toolbox/menu-manager/index.php');
$canRenameMenu = $menu['menu_location'] === 'custom';
$items=menu_manager_rows($pdo,$id);$pageTitle='Edit '.$menu['menu_title'];$activeMenu='menus';require __DIR__.'/../../../includes/header.php';
?>
<style>
.me-page{padding:15px 22px;color:#26384b}.me-top-row{display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #d6d9de;padding-bottom:10px;margin-bottom:10px}.me-top-actions{display:flex;gap:10px}.me-back,.me-btn{display:inline-block;border:1px solid #d1d6dc;border-radius:5px;padding:9px 13px;background:#fff;color:#20344a;cursor:pointer;text-decoration:none;font-weight:600;white-space:nowrap}.me-back:hover,.me-btn:hover{background:#e9f3fa;color:#12698c;border-color:#55a5c7}.me-blue{background:#2b6fd5;color:white;border-color:#2b6fd5}.me-blue:hover{background:#1958ba;color:white}.me-green{background:#00977e;color:white;border-color:#00977e}.me-green:hover{background:#007b68;color:#fff}.me-shortcode{color:#294a65}.me-settings-button{background:#294a65;color:#fff}.me-head{position:sticky;top:0;z-index:20;background:#253444;color:#fff;padding:10px;display:flex;align-items:center;gap:10px}.me-head strong{font-size:19px;margin-right:auto}.me-stack{padding:14px 24px}.me-item{position:relative;background:#e9eef3;border:1px solid #d7dce1;border-radius:26px;padding:12px 14px;margin:12px 0;display:grid;grid-template-columns:24px minmax(130px,1fr) minmax(130px,1fr) auto auto auto auto 38px 85px;gap:9px;align-items:center;box-shadow:0 1px 2px #0001}.me-item.child{margin-left:20px}.me-grip{background:#354c61;color:white;border-radius:8px;padding:12px 5px;cursor:grab}.me-item input[type=text],.me-item textarea{width:100%;box-sizing:border-box;border:1px solid #ddd;border-radius:8px;padding:10px;background:#fff;color:#24364a}.me-item textarea{resize:vertical;min-height:38px}.me-check{white-space:nowrap;font-size:13px}.me-open-link{white-space:nowrap;color:#1768ba;font-size:13px;text-decoration:none}.me-open-link:hover{color:#0797ae;text-decoration:underline}.me-gear{background:#294a65;color:#fff;border:0;border-radius:5px;padding:9px;cursor:pointer;transition:background .15s,transform .15s}.me-gear:hover{background:#087f9a;transform:translateY(-1px)}.me-actions{position:relative}.me-menu{position:absolute;right:0;z-index:25;background:white;box-shadow:0 4px 15px #0002;border-radius:4px;min-width:150px}.me-menu[hidden],.me-settings[hidden],.me-parent[hidden]{display:none!important}.me-menu button{display:block;width:100%;text-align:left;border:0;background:white;padding:9px;cursor:pointer}.me-menu button:hover{background:#e9f3fa;color:#12698c}.me-settings{grid-column:2/-1;display:grid;grid-template-columns:repeat(5,minmax(120px,1fr));gap:14px;padding:12px 0 8px;border-top:1px solid #cbd5df}.me-settings label{font-size:12px;font-weight:600;display:flex;flex-direction:column;gap:6px;color:#32485c}.me-settings input{width:100%;box-sizing:border-box;height:39px;padding:9px 11px;margin:0;border:1px solid #d4dbe2;border-radius:7px;background:#fff;font:inherit;font-weight:400}.me-settings input:focus{outline:2px solid #b7e0d9;border-color:#078b79}.me-support{font-size:10px;font-weight:400;color:#778694;line-height:1.35}.me-footer{display:flex;gap:10px;margin:10px 42px 25px}.me-headmenu{position:relative}.me-sort{background:#d4e5f4!important;outline:2px solid #b8d6ed}.me-parent{max-width:170px;padding:8px;border:1px solid #ccc;border-radius:5px}@media(max-width:1100px){.me-item{grid-template-columns:24px minmax(130px,1fr) minmax(130px,1fr) auto auto auto auto 38px 85px;overflow-x:auto}.me-settings{grid-template-columns:repeat(2,minmax(130px,1fr))}}


.me-top-actions .me-btn { display: inline-flex; align-items: center; gap: 6px; }
.me-top-actions .me-shortcode { border-color: #61778b; }
.me-settings-button { border-color: #294a65; }
.me-modal { color: #26384b; width: min(580px, calc(100% - 32px)); box-sizing: border-box; padding: 0; border: 1px solid #d6dce3; border-radius: 12px; box-shadow: 0 12px 40px #0004; }
.me-modal::backdrop { background: #101723d9; }
.me-dialog-header { display: flex; align-items: center; justify-content: space-between; padding: 14px 20px; border-bottom: 1px solid #d6dce3; }
.me-dialog-header h2 { margin: 0; font-size: 19px; }
.me-modal-close { border: 0; background: transparent; color: #52657a; font-size: 24px; line-height: 1; cursor: pointer; }
.me-dialog-body { padding: 16px 20px; }
.me-field + .me-field { margin-top: 14px; }
.me-field label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; }
.me-field input { width: 100%; padding: 10px; border: 1px solid #cdd6df; border-radius: 6px; box-sizing: border-box; font: inherit; }
.me-field input[readonly] { background: #f0f3f6; }
.me-required { color: #a33131; }
.me-help { margin: 5px 0 0; font-size: 12px; color: #52657a; }
.me-modal-actions { padding: 12px 20px; border-top: 1px solid #d6dce3; }
.me-modal-actions button { width: 100%; }
@media (max-width: 560px) { .me-top-row { flex-wrap: wrap; gap: 8px; } .me-top-actions { flex-wrap: wrap; } }
</style>
<main class="me-page">
<div class="me-top-row">
    <a class="me-back" href="index.php">&#8617; Back</a>
    <div class="me-top-actions">
        <button type="button" class="me-btn me-shortcode" data-copy="[menu=<?=e($menu['menu_name'])?>]"><i class="fa fa-copy" aria-hidden="true"></i><span data-copy-label>Copy Shortcode</span></button>
        <button type="button" class="me-btn me-settings-button" id="meSettingsOpen"><i class="fa fa-cog" aria-hidden="true"></i> Edit Menu Settings</button>
    </div>
</div>
<form action="save.php" method="post" id="meForm"><input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save_items"><input type="hidden" name="menu_id" value="<?=$id?>">
<div class="me-head"><strong><?=e($menu['menu_title'])?></strong><div class="me-actions me-headmenu"><button class="me-btn" type="button" data-menu>Actions &#9662;</button><div class="me-menu" hidden><button type="button" id="meExpand">Expand Menu Links</button><button type="button" data-copy="[menu=<?=e($menu['menu_name'])?>]">Copy Shortcode</button></div></div><button type="button" class="me-btn me-blue" id="meNew">NEW LINK +</button><button type="submit" class="me-btn me-green">SAVE CHANGES</button></div>
<div class="me-stack" id="meStack" data-site-base="<?=e(site_url())?>" data-menu-paths="<?=e(json_encode(menu_manager_paths()))?>">
<?php foreach($items as $item):$meta=json_decode((string)($item['json_meta']??''),true);if(!is_array($meta))$meta=[];$key='old'.(int)$item['menu_item_id'];$parent=(int)$item['master_id'];$target=$item['menu_target']==='_blank';$nofollow=str_contains((string)$item['menu_rel'],'nofollow');$hidden=$item['menu_display']==='0';?>
<div class="me-item <?=$parent?'child':''?>" draggable="true" data-row data-key="<?=$key?>"><span class="me-grip" title="Drag to reorder">&#8942;&#8942;</span><textarea data-f="label" name="rows[<?=$key?>][label]" placeholder="Enter Menu Text"><?=e($item['menu_name'])?></textarea><input data-f="url" type="text" name="rows[<?=$key?>][url]" value="<?=e(menu_manager_editor_path((string)$item['menu_link']))?>" placeholder="Enter URL (optional)"><label class="me-check"><input data-f="target" type="checkbox" name="rows[<?=$key?>][target]" value="_blank" <?=$target?'checked':''?>> Open New Window</label><label class="me-check"><input data-f="nofollow" type="checkbox" name="rows[<?=$key?>][nofollow]" value="1" <?=$nofollow?'checked':''?>> Add rel="nofollow"</label><label class="me-check"><input data-f="hidden" type="checkbox" name="rows[<?=$key?>][hidden]" value="1" <?=$hidden?'checked':''?>> Hide Item</label><a class="me-open-link" data-open-link href="<?=e(menu_manager_public_url((string)$item['menu_link'])?:'#')?>" target="_blank" rel="noopener">Open Link &#8599;</a><select data-f="parent" class="me-parent" name="rows[<?=$key?>][parent]" hidden><option value="">Top level</option><?php foreach($items as $p):if((int)$p['menu_item_id']===(int)$item['menu_item_id'])continue?><option value="old<?=(int)$p['menu_item_id']?>" <?=$parent===(int)$p['menu_item_id']?'selected':''?>><?=e($p['menu_name']?:'Menu item')?></option><?php endforeach?></select><button type="button" class="me-gear" data-settings title="Edit Menu Link">&#9881;</button><div class="me-actions"><button type="button" class="me-btn" data-menu>Actions &#9662;</button><div class="me-menu" hidden><button type="button" data-add-child>Add Menu Item</button><button type="button" data-clone>Clone Menu Item</button><button type="button" data-delete>Delete</button></div></div>
<div class="me-settings" hidden><label>Link Title Text<input data-f="title" type="text" name="rows[<?=$key?>][title]" value="<?=e($item['menu_title'])?>" placeholder="Enter meta title text"></label><label>Menu Item Inline Attribute<input data-f="link_attr" type="text" name="rows[<?=$key?>][link_attr]" value="<?=e($meta['link_attr']??'')?>" placeholder='Ex: style="float:left;"'></label><label>Outer &lt;li&gt; Inline Attribute<input data-f="li_attr" type="text" name="rows[<?=$key?>][li_attr]" value="<?=e($meta['li_attr']??'')?>" placeholder='Ex: style="float:left;"'></label><label>Menu Item CSS Class<input data-f="link_class" type="text" name="rows[<?=$key?>][link_class]" value="<?=e($item['menu_class'])?>" placeholder="Ex: class-name"><span class="me-support">FOR PRICING PAGE USE: title or price or sub-price</span></label><label>Outer &lt;li&gt; CSS Class<input data-f="li_class" type="text" name="rows[<?=$key?>][li_class]" value="<?=e($item['menu_li_class'])?>" placeholder="Ex: class-name"></label></div></div>
<?php endforeach?></div><div class="me-footer"><button type="button" class="me-btn me-blue" id="meNewBottom">New Link +</button><button type="submit" class="me-btn me-green">Save Changes</button></div></form></main>
<template id="meTemplate"><div class="me-item" draggable="true" data-row><span class="me-grip">&#8942;&#8942;</span><textarea data-f="label" placeholder="Enter Menu Text"></textarea><input data-f="url" type="text" placeholder="Enter URL (optional)"><label class="me-check"><input data-f="target" type="checkbox" value="_blank"> Open New Window</label><label class="me-check"><input data-f="nofollow" type="checkbox" value="1"> Add rel="nofollow"</label><label class="me-check"><input data-f="hidden" type="checkbox" value="1"> Hide Item</label><a class="me-open-link" data-open-link href="#" target="_blank" rel="noopener">Open Link &#8599;</a><select data-f="parent" class="me-parent" hidden><option value="">Top level</option></select><button type="button" class="me-gear" data-settings>&#9881;</button><div class="me-actions"><button type="button" class="me-btn" data-menu>Actions &#9662;</button><div class="me-menu" hidden><button type="button" data-add-child>Add Menu Item</button><button type="button" data-clone>Clone Menu Item</button><button type="button" data-delete>Delete</button></div></div><div class="me-settings" hidden><label>Link Title Text<input data-f="title" placeholder="Enter meta title text"></label><label>Menu Item Inline Attribute<input data-f="link_attr" placeholder='Ex: style="float:left;"'></label><label>Outer &lt;li&gt; Inline Attribute<input data-f="li_attr" placeholder='Ex: style="float:left;"'></label><label>Menu Item CSS Class<input data-f="link_class" placeholder="Ex: class-name"><span class="me-support">FOR PRICING PAGE USE: title or price or sub-price</span></label><label>Outer &lt;li&gt; CSS Class<input data-f="li_class" placeholder="Ex: class-name"></label></div></div></template>
<dialog class="me-modal" id="meSettingsDialog" aria-labelledby="meSettingsTitle">
    <form action="save.php" method="post">
        <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>">
        <input type="hidden" name="action" value="save_settings">
        <input type="hidden" name="menu_id" value="<?=$id?>">
        <div class="me-dialog-header">
            <h2 id="meSettingsTitle">Edit Menu</h2>
            <button type="button" class="me-modal-close" id="meSettingsCancel" aria-label="Close">&times;</button>
        </div>
        <div class="me-dialog-body">
            <div class="me-field">
                <label for="meMenuTitle"><span class="me-required" aria-hidden="true">*</span> Menu Name</label>
                <input id="meMenuTitle" name="menu_title" required maxlength="255" value="<?=e($menu['menu_title'])?>" aria-describedby="meTitleHelp">
                <p class="me-help" id="meTitleHelp">Display name shown in Menu Manager.</p>
            </div>
            <div class="me-field">
                <label for="meSystemName"><span class="me-required" aria-hidden="true">*</span> System Name</label>
                <input id="meSystemName" name="menu_name" pattern="[A-Za-z0-9_]+" maxlength="35" value="<?=e($menu['menu_name'])?>" <?=$canRenameMenu?'required':'readonly'?> aria-describedby="meSystemHelp">
                <p class="me-help" id="meSystemHelp"><?=$canRenameMenu?'Used in shortcodes. Use letters, numbers, and underscores.':'This built-in name connects the menu to its public placement.'?></p>
            </div>
            <div class="me-field">
                <label for="meMenuClass">Menu CSS Class (Optional)</label>
                <input id="meMenuClass" name="menu_div_class" maxlength="60" value="<?=e($menu['menu_div_class'])?>" aria-describedby="meClassHelp">
                <p class="me-help" id="meClassHelp">Applied to the menu's outer list.</p>
            </div>
        </div>
        <div class="me-modal-actions"><button class="me-btn me-green" type="submit">Save &amp; Continue</button></div>
    </form>
</dialog>
<script>
(function(){const stack=document.getElementById('meStack'),template=document.getElementById('meTemplate');let seq=Date.now();
const menuPaths = JSON.parse(stack.dataset.menuPaths);
function updateOpenLink(row) {
    const link = row.querySelector('[data-open-link]');
    const value = row.querySelector('[data-f="url"]').value.trim();
    const siteBase = stack.dataset.siteBase;
    let href = value || '#';
    if (value && !/^(?:[a-z][a-z0-9+.-]*:|\/\/|#)/i.test(value)) {
        const localPath = value.startsWith(siteBase) ? value.slice(siteBase.length) : value.replace(/^\/?website\//, '');
        const [, path, suffix] = localPath.match(/^\/?([^?#]*)(.*)$/);
        const checkout = path.match(/^checkout\/(\d+)(?:\/|$)/i);
        const alias = path.replace(/\/$/, '').toLowerCase();
        const page = Object.hasOwn(menuPaths, alias) ? menuPaths[alias] : path;
        href = siteBase + (checkout ? 'create-account.php?plan=' + checkout[1] : page + suffix);
    }
    link.href = href;
    link.style.visibility = value ? 'visible' : 'hidden';
}
function refreshParents(){const rows=[...stack.querySelectorAll('[data-row]')];rows.forEach(row=>{const select=row.querySelector('[data-f="parent"]'),current=select.value;select.innerHTML='<option value="">Top level</option>'+rows.filter(x=>x!==row).map(x=>'<option value="'+x.dataset.key+'">'+(x.querySelector('[data-f="label"]')?.value||'Menu item').replace(/[&<>"']/g,'')+'</option>').join('');select.value=current})}function bindRowMenu(w){if(w.dataset.menuEventsBound==='1')return;const menu=w.querySelector('.me-menu'),button=w.querySelector('[data-menu]');if(!menu||!button)return;w.dataset.menuEventsBound='1';w.addEventListener('mouseenter',()=>menu.hidden=false);w.addEventListener('mouseleave',()=>{if(w.dataset.pinned!=='1')menu.hidden=true});button.addEventListener('click',event=>{event.stopPropagation();if(w.dataset.pinned==='1'){delete w.dataset.pinned;menu.hidden=true}else{w.dataset.pinned='1';menu.hidden=false}})}function addRow(after,parent=''){const key='new'+(++seq),node=template.content.firstElementChild.cloneNode(true);bindRowMenu(node.querySelector('.me-actions'));node.dataset.key=key;if(parent)node.classList.add('child');node.querySelectorAll('[data-f]').forEach(el=>el.name='rows['+key+']['+el.dataset.f+']');node.querySelector('[data-open-link]').style.visibility='hidden';after?after.after(node):stack.appendChild(node);refreshParents();if(parent)node.querySelector('[data-f="parent"]').value=parent;return node}document.getElementById('meNew').onclick=()=>addRow();document.getElementById('meNewBottom').onclick=()=>addRow();if(!stack.querySelector('[data-row]'))addRow();document.querySelectorAll('.me-actions').forEach(bindRowMenu);stack.addEventListener('input',e=>{if(e.target.matches('[data-f="url"]'))updateOpenLink(e.target.closest('[data-row]'));if(e.target.matches('[data-f="label"]'))refreshParents()});stack.addEventListener('click',e=>{const row=e.target.closest('[data-row]');if(!row||e.target.closest('[data-menu]'))return;if(e.target.closest('[data-settings]')){const p=row.querySelector('.me-settings');p.hidden=!p.hidden}else if(e.target.closest('[data-delete]')){row.remove();refreshParents()}else if(e.target.closest('[data-add-child]'))addRow(row,row.dataset.key);else if(e.target.closest('[data-clone]')){const copy=addRow(row,row.querySelector('[data-f="parent"]').value);row.querySelectorAll('[data-f]').forEach(el=>{const dst=copy.querySelector('[data-f="'+el.dataset.f+'"]');if(dst){if(el.type==='checkbox')dst.checked=el.checked;else dst.value=el.value}});updateOpenLink(copy);refreshParents()}});document.getElementById('meExpand').onclick=()=>document.querySelectorAll('.me-settings').forEach(x=>x.hidden=false);document.querySelectorAll('[data-copy]').forEach(button => {
    const label = button.querySelector('[data-copy-label]') || button;
    const original = label.textContent;
    button.onclick = async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copy);
            label.textContent = 'Copied!';
            setTimeout(() => label.textContent = original, 1300);
        } catch (error) {
            window.prompt('Copy shortcode:', button.dataset.copy);
        }
    };
});
const settingsDialog = document.getElementById('meSettingsDialog');
document.getElementById('meSettingsOpen').onclick = () => settingsDialog.showModal();
document.getElementById('meSettingsCancel').onclick = () => settingsDialog.close();
let drag=null;stack.addEventListener('dragstart',e=>{drag=e.target.closest('[data-row]');if(drag)e.dataTransfer.setData('text/plain','menu-row')});stack.addEventListener('dragover',e=>{e.preventDefault();const target=e.target.closest('[data-row]');if(target&&target!==drag)target.classList.add('me-sort')});stack.addEventListener('dragleave',e=>e.target.closest('[data-row]')?.classList.remove('me-sort'));stack.addEventListener('drop',e=>{e.preventDefault();const target=e.target.closest('[data-row]');if (target && drag && target !== drag) {
    const bounds = target.getBoundingClientRect();
    if (e.clientY < bounds.top + bounds.height / 2) target.before(drag);
    else target.after(drag);
}document.querySelectorAll('.me-sort').forEach(x=>x.classList.remove('me-sort'))});stack.addEventListener('dragend',()=>drag=null);})();
</script>
<?php require __DIR__.'/../../../includes/footer.php'; ?>
