import {createMessageGridTransfer} from './message-grid-transfer.js';

export async function mountMailings(root, config) {
	const {mg,md,schema,endpoint,csrf,labels,strings,dialogStrings,formats,exportKeys} = config;
	const status = root.querySelector('[data-status]');
	const life = new AbortController();
	const node = (tag,text) => {const el=document.createElement(tag); if (text !== undefined) el.textContent=text; return el;};
	let grid, panel, pending = false;
	const form = () => {const content=node('div');content.className='messagehub-mailing-form';return content;};
	const dialog = md.createStandardDialog({id:root.id+'_dialog',strings:dialogStrings,size:'large',title:labels.title,
		surfaceClassName:'messagehub-mailing-dialog',content:node('div'),closeButtonPlugin:{label:labels.close},statusPlugin:{renderEmpty:false},buttons:[]});
	dialog.init();
	dialog.on('afterClose',()=>{if(panel){window.BASE3AudienceEditor.unbindAll(panel);panel=null;}});
	function destroy() {
		if (life.signal.aborted) return;
		life.abort(); observer.disconnect(); window.removeEventListener('pagehide',destroy);
		if (panel) window.BASE3AudienceEditor.unbindAll(panel);
		grid?.destroy(); dialog.destroy();
	}
	const observer = new MutationObserver(()=>{if(!root.isConnected)destroy();});
	observer.observe(document.body,{childList:true,subtree:true});
	window.addEventListener('pagehide',destroy,{once:true});
	async function request(mode,id,extra={}) {
		const response=await fetch(endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',signal:life.signal,
			headers:{'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},body:JSON.stringify({mode,id,csrf,...extra})});
		if ([401,403].includes(response.status)) {destroy();root.replaceChildren(status);throw new Error('denied');}
		if (!response.ok) throw new Error('request');
		const result=await response.json();
		if (!result.ok) throw new Error('request');
		return result;
	}
	function safe(action) {
		return async (...args)=>{
			if(pending||life.signal.aborted)return;
			pending=true;
			try {await action(...args);}
			catch (_) {
				if(panel && !life.signal.aborted) dialog.execute('setStatus',{message:labels.error,type:'error'});
				else status.textContent=labels.error;
			}
			finally {pending=false;}
		};
	}
	function show(title,content,buttons=[]) {
		if (panel) window.BASE3AudienceEditor.unbindAll(panel);
		panel=content;
		dialog.execute('clearStatus');
		dialog.execute('setTitle',title);
		dialog.execute('setContent',content);
		dialog.execute('setButtons',buttons);
		dialog.open();
		window.BASE3AudienceEditor.bindAll(content);
	}
	function rows(content) {
		return [...content.querySelectorAll('[data-audience-list] > [data-audience-row]')].map(row=>{
			const kind=row.querySelector('[data-audience-kind]').value;
			const value=row.querySelector('[name$="[value]"]:not(:disabled)')?.value || '';
			const cfg=row.querySelector('[data-audience-json]').value;
			for (const control of row.querySelectorAll('input,select,textarea')) {
				if(!control.disabled && !control.checkValidity()){control.reportValidity();throw new Error('invalid');}
			}
			if (kind !== 'expression' && !value) throw new Error('assignment');
			return {kind,value,config:cfg};
		});
	}
	async function changed(action,row,fields={}) {
		await request(action,row.id,fields);
		dialog.close();
		status.textContent=labels.saved;
		await grid.reload({page:1});
	}
	const edit=safe(async row=>{
		const data=await request('detail',row.id);
		const content=form();
		const enable=node('input');enable.type='checkbox';enable.checked=data.settings.enabled;
		const label=node('label');label.className='messagehub-mailing-check';label.append(enable,node('span',labels.enabled));content.append(label);
		const audience=node('div');audience.innerHTML=data.editor;
		const policy=schema.createPolicyEditor(data.policies,data.settings.policy,labels);
		const fields=schema.createEditor(data.schema,data.settings.configuration,labels);
		for(const [title,child] of [[labels.audience,audience],['',policy.element],[labels.configuration,fields.element]]) {
			if (!child.childElementCount) continue;
			const group=node('section');group.className='messagehub-mailing-section';
			if(title) group.append(node('h4',title));
			group.append(child);content.append(group);
		}
		show(row.label,content,[{key:'save',label:labels.save,primary:true,action:safe(()=>changed('save',row,{rows:rows(audience),
			settings:{enabled:enable.checked,policy:policy.read(),configuration:fields.read() || {}}}))}]);
	});
	const recipients=safe(async (row,page=1)=>{
		const data=await request('recipients',row.id,{page});
		const content=form();
		content.append(node('p',labels.eligible+': '+data.eligible+' / '+data.total));
		const list=node('ul');list.className='messagehub-mailing-recipient-list';
		data.rows.forEach(item=>{const entry=node('li');entry.append(node('span',item.name+' ('+item.id+')'),mg.createStatusPill(labels[item.reason],item.reason==='eligible'?'success':'disabled'));list.append(entry);});
		content.append(list);
		show(labels.recipients,content,[
			...(page>1?[{key:'previous',label:labels.previous,action:()=>recipients(row,page-1)}]:[]),
			...(page*50<data.total?[{key:'next',label:labels.next,action:()=>recipients(row,page+1)}]:[])
		]);
	});
	const preview=safe(async row=>{
		const data=await request('select_user',row.id);
		const content=form();content.innerHTML=data.editor;
		const selected=()=>{const r=rows(content);if(r.length!==1||r[0].kind!=='user'||!r[0].value)throw new Error('user');return r[0].value;};
		show(labels.select_user,content,[{key:'preview',label:labels.preview,primary:true,action:safe(async ()=>{
			const user=selected(),result=await request('preview',row.id,{user});
			const view=form();view.append(node('h4',result.subject));
			const body=node('pre',result.body);body.className='messagehub-mailing-preview';view.append(body);
			view.append(node('p',labels.attachments+': '+(result.attachments.join(', ')||labels.none_label)),mg.createStatusPill(labels[result.reason],result.reason==='eligible'?'success':'disabled'));
			show(labels.preview,view,result.reason==='eligible'?[{key:'test',label:labels.test,primary:true,action:safe(()=>changed('test',row,{user}))}]:[]);
		})}]);
	});
	const confirm=(row,action)=>show(labels[action],node('p',row.label),[{key:action,label:labels[action],primary:true,action:safe(()=>changed(action,row))}]);
	const transfer=createMessageGridTransfer({mg,endpoint,getState:()=>grid.getState(),signal:life.signal,status,filename:'mailings',
		formats,exportKeys,fieldNames:{},labels,strings,csrf});
	const actions=[
		{key:'edit',icon:'pencil',label:labels.edit,onClick:({row})=>edit(row)},
		{key:'enable',icon:'check-circle-fill',label:labels.enable,onClick:({row})=>confirm(row,'enable'),isVisible:({row})=>!row.enabled},
		{key:'disable',icon:'pause-circle-fill',label:labels.disable,onClick:({row})=>confirm(row,'disable'),isVisible:({row})=>!!row.enabled},
		{key:'recipients',icon:'person',label:labels.recipients,onClick:({row})=>recipients(row)},
		{key:'preview',icon:'eye',label:labels.preview,onClick:({row})=>preview(row)},
		{key:'run',icon:'play',label:labels.run,onClick:({row})=>confirm(row,'run')},
		...transfer.rowActions
	];
	const fields=[{key:'id',label:labels.id,type:'text'},{key:'plugin',label:labels.plugin,type:'text'},
		{key:'enabled',label:labels.enabled,type:'select',options:[{value:'',label:labels.all},{value:'1',label:labels.enable},{value:'0',label:labels.disable}]}];
	const adapter=new mg.AjaxAdapter({url:endpoint,method:'GET',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'},
		fetchOptions:{credentials:'same-origin',cache:'no-store',signal:life.signal},
		mapRequest:r=>({page:r.page,pageSize:r.pageSize,search:r.search,sort:r.sortKey,direction:r.sortDirection,
			...Object.fromEntries(fields.map(f=>['filters['+f.key+']',grid.getState().filters?.[f.key]]))}),
		mapResponse:r=>{if(!r?.ok||!Array.isArray(r.data)||!Number.isInteger(r.total))throw new Error();return {rows:r.data,total:r.total};}});
	const column=key=>({key,label:labels[key],width:key==='label'||key==='policy'?280:160,...(key==='id'?{render:v=>mg.createCellLabel(v,{icon:'calendar3'})}:key==='enabled'?{render:v=>mg.createStatusPill(v?labels.enabled:labels.disabled,v?'enabled':'disabled')}:key==='audience'?{render:v=>mg.createCellPills(v,{emptyText:labels.none_label})}:key==='last'?{render:v=>v?new Date(v*1000).toLocaleString():labels.none_label}:key==='status'?{render:v=>mg.createStatusPill(labels[v]||v,v==='complete'?'success':v)}:key==='policy'?{render:(v,row)=>{const cell=node('div');cell.className='messagehub-mailing-policy';cell.append(node('span',row.policy_label || labels[v] || v));if(row.policy_data_text){const detail=node('small',row.policy_data_text);cell.append(detail);}return cell;}}:{})});
	grid=new mg.ModularGrid(root.querySelector('[data-grid]'),{strings,adapter,dataMode:'server',
		server:{searchDebounceMs:220,watchStateKeys:['query','filters']},
		layout:{type:'stack',children:[{type:'zone',key:'toolbar'},{type:'zone',key:'filters'},{type:'view',key:'main',className:'mg-admin-table-view'},{type:'zone',key:'footerInfo'}]},
		features:{paging:false},pageSize:50,sort:{key:'label',direction:'asc'},
		plugins:[...transfer.plugins,mg.SearchPlugin,mg.ResetPlugin,mg.FiltersPlugin,mg.HeaderMenuPlugin,mg.ColumnVisibilityPlugin,mg.RowActionsPlugin,mg.InfoPlugin,mg.ActionStatusPlugin,mg.InfiniteScrollPlugin],
		pluginOptions:{...transfer.pluginOptions,search:{zone:'toolbar',order:10,label:labels.search,placeholder:strings.searchPlaceholder},
			reset:{zone:'toolbar',order:20,label:labels.reset,sections:['query','filters','columns','selection']},
			filters:{zone:'filters',order:10,stateKey:'filters',showClearButton:true,clearLabel:strings.clearFilters,fields},
			columnVisibility:{zone:''},rowActions:{headerMenu:{enabled:true,items:[{type:'columnVisibility',label:strings.columns,showReset:true,resetLabel:strings.resetColumns}]},items:actions},
			info:{zone:'footerInfo',order:10,displayMode:'loaded'},actionStatus:{zone:'footerInfo',order:20,element:status},
			infiniteScroll:{threshold:180,pageSize:50,containerSelector:'.mg-table-scroll'}},
		columns:exportKeys.filter(key=>key!=='policy_data_text').map(column)});
	grid.events.on('data:error',event=>{status.textContent=labels.error;if([401,403].includes(event.status)){destroy();root.replaceChildren(status);}});
	await grid.init();
}
