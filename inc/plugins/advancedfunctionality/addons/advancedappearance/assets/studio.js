'use strict';
(() => {
  const seedNode=document.getElementById('aa-studio-seed'); if(!seedNode) return;
  const seed=JSON.parse(seedNode.textContent), $=id=>document.getElementById(id);
  const target=seed.target, surface=seed.surface;
  const editable=Object.entries(surface.components).filter(([,meta])=>meta.editable_fields.length);
  const labels=Object.fromEntries(editable.map(([key,value])=>[key,value.label]));
  const selectors=Object.fromEntries(editable.map(([key,value])=>[key,value.selector]));
  const en=seed.strings.english;
  const tr=(ru,english)=>en?english:ru;
  const available=seed.state==='available';
  const englishLabels={
    "Цвет фона": "Background color",
    "Второй цвет градиента": "Gradient end color",
    "Угол градиента": "Gradient angle",
    "Прозрачность цвета": "Color opacity",
    "Затемнение изображения": "Darkening",
    "Позиция фона": "Background position",
    "Масштаб фона": "Background size",
    "Текст": "Text color",
    "Ссылки": "Links",
    "Заголовки": "Headings",
    "Рамки": "Border color",
    "Кнопки": "Buttons",
    "Акцент": "Accent",
    "Семейство шрифта": "Font family",
    "Размер шрифта": "Font size",
    "Жирность": "Font weight",
    "Межстрочный интервал": "Line height",
    "Межбуквенный интервал": "Letter spacing",
    "Скругление": "Corner radius",
    "Толщина рамки": "Border width",
    "Тень": "Shadow",
    "Внутренний отступ": "Padding",
    "Декоративная линия": "Divider",
    "URL фонового изображения": "Background image URL",
    "URL изображения": "Image URL",
    "Изображение": "Image",
    "Насыщенность фонового изображения": "Background image saturation",
    "Повторение фона": "Background repeat",
    "Распределение затенения": "Overlay distribution",
    "Режим затенения": "Overlay mode",
    "Цвет затенения": "Overlay color",
    "Интенсивность затенения": "Overlay strength",
    "Градиент затенения · начало": "Overlay gradient start",
    "Градиент затенения · конец": "Overlay gradient end",
    "Направление градиента": "Overlay angle",
    "Цвет дымки": "Haze color",
    "Интенсивность дымки": "Haze intensity",
    "Непрозрачность дымки": "Haze opacity",
    "Направление дымки": "Haze angle",
    "Цвет свечения": "Glow color",
    "Интенсивность свечения": "Glow intensity",
    "Цвет камней": "Gem color",
    "Свечение камней": "Gem glow",
    "Цвет иконок": "Icon color",
    "Цвет чисел": "Value color",
    "Цвет активного состояния": "Interactive color",
    "Кадрирование": "Image fit",
    "Положение изображения": "Image position",
    "Масштаб изображения": "Image scale",
    "Текст подписи плашки": "Badge label",
    "Начертание": "Font style",
    "Выравнивание": "Alignment",
    "Цвет разделителя цитаты": "Quote divider color",
    "Фон при наведении": "Interactive background",
    "Граница при наведении": "Interactive border",
    "Фон": "Background",
    "Цвета": "Colors",
    "Типографика": "Typography",
    "Блоки": "Frame",
    "Дополнительно": "Other",
    "Дымка": "Haze",
    "Затенение": "Overlay",
    "Декоративные камни": "Gems",
    "Свечение": "Glow",
    "Подписи плашки": "Badge labels",
    "Равномерно": "Uniform",
    "Градиент": "Gradient",
    "Без затенения": "No overlay",
    "Затемнить": "Darken",
    "Осветлить": "Lighten",
    "Заполнить": "Cover",
    "Вписать": "Contain",
    "Исходный размер": "Original size",
    "По центру": "Center",
    "Сверху": "Top",
    "Снизу": "Bottom",
    "Слева": "Left",
    "Справа": "Right",
    "Обычное": "Normal",
    "Курсив": "Italic",
    "Не повторять": "No repeat",
    "Повторять": "Repeat",
    "По горизонтали": "Repeat horizontally",
    "По вертикали": "Repeat vertically",
    "Сбросить всю область": "Reset area",
    "Сбросить группу": "Reset group",
    "Наследовать палитру форума": "Use forum palette",
    "Наследовать палитру стихии": "Use element palette",
    "Наследовать": "Inherit",
    "Наследуется": "Inherited",
    "Интенсивность": "Intensity",
    "Скорость": "Speed",
    "Плотность": "Density",
    "Непрозрачность": "Opacity",
    "Загрузить / выбрать в Gallery": "Choose or upload in Gallery",
    "Убрать изображение": "Remove image",
    "Вернуть исходное изображение": "Use inherited image",
    "Фон не переопределён": "Inherited image",
    "Gallery picker недоступен. Проверьте разрешения и настройки Gallery.": "Gallery picker is unavailable. Check Gallery permissions and settings.",
    "100% — базовый размер. В режиме заполнения значения ниже 100% не уменьшают изображение, чтобы не оставлять пустые края.": "100% is the base size. Cover mode keeps the image large enough to fill the frame.",
    "Интенсивность задаёт непрозрачность линейно. Начало и конец — позиции перехода: до начала затенения нет, после конца достигается выбранная интенсивность. 0° — снизу вверх, 180° — сверху вниз.": "Strength controls opacity. The start and end set the transition positions. At 0° the overlay rises from the bottom, at 180° it descends from the top.",
    "Насыщенность: 100% — исходные цвета, 0% — чёрно-белое фоновое изображение.": "Saturation: 100% keeps original colors, 0% is grayscale."
  };
  const localize=text=>en?(englishLabels[text]||text):text;
  const names={background_color:'Цвет фона',gradient_color:'Второй цвет градиента',gradient_angle:'Угол градиента',background_opacity:'Прозрачность цвета',darkening:'Затемнение изображения',background_position:'Позиция фона',background_size:'Масштаб фона',text_color:'Текст',link_color:'Ссылки',heading_color:'Заголовки',border_color:'Рамки',button_color:'Кнопки',accent_color:'Акцент',font_family:'Семейство шрифта',font_size:'Размер шрифта',font_weight:'Жирность',line_height:'Межстрочный интервал',letter_spacing:'Межбуквенный интервал',radius:'Скругление',border_width:'Толщина рамки',shadow:'Тень',padding:'Внутренний отступ',decorative_line:'Декоративная линия'};
  Object.assign(names,{background_url:'URL фонового изображения',image_url:'URL изображения',image_media_id:'Изображение',background_saturation:'Насыщенность фонового изображения',background_repeat:'Повторение фона',overlay_gradient:'Распределение затенения',overlay_mode:'Режим затенения',overlay_color:'Цвет затенения',overlay_intensity:'Интенсивность затенения',overlay_start:'Градиент затенения · начало',overlay_end:'Градиент затенения · конец',overlay_angle:'Направление градиента',haze_color:'Цвет дымки',haze_intensity:'Интенсивность дымки',haze_opacity:'Непрозрачность дымки',haze_angle:'Направление дымки',glow_color:'Цвет свечения',glow_intensity:'Интенсивность свечения',gem_color:'Цвет камней',gem_glow:'Свечение камней',icon_color:'Цвет иконок',value_color:'Цвет чисел',hover_color:'Цвет активного состояния',image_fit:'Кадрирование',image_position:'Положение изображения',image_scale:'Масштаб изображения',label_text:'Текст подписи плашки',font_style:'Начертание'});
  Object.assign(names,{text_align:'Выравнивание',divider_color:'Цвет разделителя цитаты',hover_background_color:'Фон при наведении',hover_border_color:'Граница при наведении'});
  const groups={'Фон':['background_media_id','background_color','gradient_color','gradient_angle','background_opacity','darkening','background_position','background_size'],'Цвета':['text_color','link_color','heading_color','border_color','button_color','accent_color'],'Типографика':['font_family','font_size','font_weight','line_height','letter_spacing'],'Блоки':['radius','border_width','shadow','padding'],'Дополнительно':['decorative_line']};
  Object.assign(groups,{'Изображение':['image_media_id','image_url','image_fit','image_position','image_scale'],'Дымка':['haze_color','haze_intensity','haze_opacity','haze_angle'],'Затенение':['overlay_mode','overlay_gradient','overlay_color','overlay_intensity','overlay_start','overlay_end','overlay_angle'],'Декоративные камни':['gem_color','gem_glow'],'Свечение':['glow_color','glow_intensity'],'Подписи плашки':['label_text']});
  groups['Фон'].push('background_url','background_repeat','background_saturation');groups['Цвета'].push('icon_color','value_color','hover_color');groups['Типографика'].push('font_style','text_align');groups['Цвета'].push('divider_color','hover_background_color','hover_border_color');
  const enumLabels={uniform:'Равномерно',linear:'Градиент',none:'Без затенения',darken:'Затемнить',lighten:'Осветлить',cover:'Заполнить',contain:'Вписать',auto:'Исходный размер',center:'По центру',top:'Сверху',bottom:'Снизу',left:'Слева',right:'Справа',normal:'Обычное',italic:'Курсив','no-repeat':'Не повторять',repeat:'Повторять','repeat-x':'По горизонтали','repeat-y':'По вертикали'};
  let list=seed.list,id=0,settings={},baseline={},component=editable[0]?.[0],revision=0,dirty=false;
  let timer,previewTimer,previewSequence=0,rowRevision=null,recovery=null,createKey=null,published=false;
  let queue=Promise.resolve(),lastMarkup='',selectedPreview=null,actionPending=false,editorPending=false;
  function node(tag,text,className){
    const el=document.createElement(tag);
    if(text!==undefined)el.textContent=localize(text);
    if(className)el.className=className;
    return el;
  }
  function button(text,fn){
    const b=node('button',text);
    b.type='button';
    b.addEventListener('click',async()=>{
      if(b.disabled)return;
      b.disabled=true;
      try{await fn();}catch(e){showError(e);}finally{b.disabled=false;}
    });
    return b;
  }
  function status(text){$('aa-status').textContent=text;}
  function showError(e){status(e.message||tr('Не удалось выполнить действие.','The action failed.'));}
  function serial(fn){const p=queue.then(fn);queue=p.catch(()=>{});return p;}
  async function api(operation,values={}){
    const response=await fetch('apstudio.php?api=personal',{
      method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},
      body:JSON.stringify({operation,target,my_post_key:seed.csrf,...values})
    });
    const data=await response.json();
    if(!response.ok||!data.ok)throw new Error(data.error||tr('Ошибка сервера','Server error'));
    return data.data;
  }
  async function reload(){list=await api('list');cards();}

  const miniLayouts={
    postbit:['topbar','sidebar','message_background','signature'],
    profile:['banner','avatar','navigation','cards'],
    sheet:['hero','portrait','attributes','panels'],
    theme:['categories','navigation','cards','topics'],
  };
  function mini(settings){
    const box=node('div',undefined,'aa-mini aa-mini--'+target);
    box.setAttribute('aria-hidden','true');
    for(const [index,key] of miniLayouts[target].entries()){
      const area=node('span',undefined,'aa-mini-part aa-mini-part--'+index);
      const values=settings.components?.[key]||{};
      if(values.background_color)area.style.backgroundColor=values.background_color;
      if(values.text_color||settings.text_color)area.style.color=values.text_color||settings.text_color;
      const font=values.font_family||settings.font_family;
      if(seed.fonts[font])area.style.fontFamily=seed.fonts[font];
      if(typeof values.radius==='number')area.style.borderRadius=values.radius+'px';
      if(index!==1){
        area.append(node('i'));
        if(index!==0)area.append(node('i'));
      }
      box.append(area);
    }
    return box;
  }
  function cardAction(text,callback){
    return button(text,async()=>{
      if(actionPending)return;
      actionPending=true;
      try{await callback();}finally{actionPending=false;}
    });
  }
  function cards(){
    if(!list)return;
    const host=$('aa-cards'),selection=list.active_selection,slots=list.slots;
    host.replaceChildren();
    const summary=node('p',tr(
      `Бесплатные: ${slots.free} · купленные: ${slots.purchased} · занято: ${slots.used} · свободно: ${slots.available} · максимум: ${slots.maximum}`,
      `Free: ${slots.free} · purchased: ${slots.purchased} · used: ${slots.used} · available: ${slots.available} · maximum: ${slots.maximum}`
    ),'aa-slots-summary');
    if(slots.overflow)summary.append(node('strong',tr(` · сверх лимита: ${slots.overflow}`,` · over capacity: ${slots.overflow}`)));
    host.append(summary);
    const system=node('article',undefined,'aa-card'+(selection.kind==='system'?' is-active':''));
    const applyText=tr('Применить','Apply');
    const reset=cardAction(applyText,async()=>{
      await api('reset');await reload();
      status(tr('Системное оформление применено.','Default appearance applied.'));
    });
    system.append(mini({}),node('h3',tr('По умолчанию','Default')),
      node('small',selection.kind==='system'?tr('Активно · системное','Active · system'):tr('Системное','System')),reset);
    // Reset can also clear legacy fragments while the primary selection is already system.
    host.append(system);
    if(selection.kind==='catalog'){
      const catalog=node('article',undefined,'aa-card is-active');
      catalog.append(mini({}),node('h3',selection.title),node('small',tr('Активно · магазин','Active · shop')));
      host.append(catalog);
    }
    for(const row of list.presets){
      const active=selection.kind==='personal'&&selection.id===row.id;
      const card=node('article',undefined,'aa-card'+(active?' is-active':''));
      const state=[tr('Личный','Personal'), row.publication_state==='draft'?tr('Черновик','Draft'):tr('Сохранён','Published')];
      if(row.draft_json&&row.publication_state==='ready')state.push(tr('Есть черновик','Has unpublished changes'));
      if(active)state.push(tr('Активен','Active'));
      card.append(mini(readSettings(row.settings_json)),node('h3',row.title),node('small',state.join(' · ')));
      if(row.description)card.append(node('p',row.description));
      const actions=node('div',undefined,'aa-card-actions');
      if(available){
        const apply=cardAction(applyText,async()=>{
          await api('activate',{id:row.id});await reload();
          status(tr('Пресет применён.','Preset applied.'));
        });
        apply.disabled=row.publication_state!=='ready'||!row.enabled||active;
        const clone=cardAction(tr('Дублировать','Duplicate'),async()=>{
          await api('clone',{id:row.id,title:copyTitle(row.title)});await reload();
        });
        clone.disabled=!slots.available;
        actions.append(cardAction(tr('Редактировать','Edit'),()=>open(row)),apply,clone);
      }
      actions.append(cardAction(tr('Удалить','Delete'),async()=>{
        if(!confirm(tr(`Удалить пресет «${row.title}»?`,`Delete “${row.title}”?`)))return;
        await api('delete',{id:row.id});forget(row.id);await reload();
      }));
      card.append(actions);
      host.append(card);
    }
    if(available&&slots.available){
      const card=node('article',undefined,'aa-card aa-slot');
      card.append(cardAction(tr('Создать пресет','Create preset'),()=>open(null)));
      host.append(card);
    }
    if(available&&list.slot_shop&&slots.free+slots.purchased<slots.maximum){
      const card=node('article',undefined,'aa-card aa-slot'),link=node('a',tr('Купить слот','Buy a slot'));
      link.href=list.slot_shop;card.append(link);host.append(card);
    }
  }
  function copyTitle(title){return Array.from(title+tr(' · копия',' · copy')).slice(0,seed.title_limit).join('');}
  function readSettings(json){
    try{return JSON.parse(json)||{};}catch(_){return {};}
  }
  function numberLabel(value,rule){return rule[2]===100&&rule[1]===0?Math.round(value)+'%':rule[2]===1?Math.round(value*100)+'%':String(value);}
  function componentSettings(){settings.components||={};return settings.components[component]||={};}
  function updateTitle(){settings.display_title=$('aa-title').value;settings.description=$('aa-description').value;}
  function changed(){
    updateTitle();revision++;dirty=true;remember();
    $('aa-draft-status').textContent=tr('Есть изменения','Unsaved changes');
    previewSequence++;
    clearTimeout(previewTimer);previewTimer=setTimeout(()=>preview().catch(showError),200);
    clearTimeout(timer);timer=setTimeout(()=>saveDraft().catch(showError),1400);
  }
  function storageKey(savedId){
    return 'af-aa-workshop:'+seed.uid+':'+(target==='postbit'?'':target+':')+savedId;
  }
  function remember(){
    try{localStorage.setItem(storageKey(id),JSON.stringify({settings,time:Date.now(),rowRevision,createKey}));}catch(_){}
  }
  function forget(savedId){try{localStorage.removeItem(storageKey(savedId));}catch(_){}}
  function localDraft(savedId){try{return JSON.parse(localStorage.getItem(storageKey(savedId)));}catch(_){return null;}}
  function syncLocation(){
    const url=new URL(location.href);
    if(id&& !$('aa-editor').hidden)url.searchParams.set('edit',id);else url.searchParams.delete('edit');
    if(component&&!$('aa-editor').hidden)url.searchParams.set('component',component);else url.searchParams.delete('component');
    history.replaceState(null,'',url);
  }
  function open(row){
    clearTimeout(timer);clearTimeout(previewTimer);previewSequence++;
    id=row?.id||0;rowRevision=row?.revision||null;baseline=readSettings(row?.settings_json);
    published=row?.publication_state==='ready';
    const saved=localDraft(id);
    createKey=id?null:(saved?.createKey||Array.from(crypto.getRandomValues(new Uint8Array(16)),value=>value.toString(16).padStart(2,'0')).join(''));

    const matches=saved && (saved.rowRevision!==undefined?saved.rowRevision===rowRevision:saved.time>Number(row?.updated_at||0)*1000);
    recovery=saved&&!matches?saved.settings:null;
    settings=structuredClone(matches?saved.settings:(row?.draft_json?readSettings(row.draft_json):baseline));
    if(target==='postbit'){
      delete settings.canvas;
      settings.components||={};
      if(settings.avatar_media_id&&!settings.components.primary_avatar){
        settings.components.primary_avatar={image_media_id:settings.avatar_media_id};
        delete settings.avatar_media_id;
      }
      for(const [key,values] of Object.entries(settings.components)){
        if(surface.components[key]?.fields.includes('overlay_mode')&&values.darkening!==undefined&&values.overlay_mode===undefined){
          values.overlay_mode='darken';values.overlay_intensity=values.darkening;values.overlay_gradient='uniform';delete values.darkening;
        }
      }
    }
    for(const values of Object.values(settings.components||{})){
      if((values.overlay_gradient===undefined||values.overlay_gradient==='uniform')&&values.overlay_start===1&&values.overlay_end===1){
        values.overlay_gradient='uniform';delete values.overlay_start;delete values.overlay_end;
      }
    }
    $('aa-title').value=settings.display_title||row?.title||tr('Новый пресет','New preset');
    $('aa-title').maxLength=seed.title_limit;
    $('aa-description').value=settings.description??row?.description??'';
    $('aa-cards').hidden=true;$('aa-editor').hidden=false;
    $('aa-copy').disabled=!id||!list.slots.available;
    $('aa-restore').hidden=!recovery;
    dirty=Boolean(matches);
    revision++;
    $('aa-draft-status').textContent=matches?tr('Локальная копия восстановлена','Local copy restored'):
      row?.draft_json?tr('Черновик восстановлен','Draft restored'):'';
    selectedPreview=null;syncLocation();renderControls();renderCanvas();preview().catch(showError);
    $('aa-title').focus();
  }
  function renderControls(){
    const host=$('aa-field-groups');
    host.replaceChildren();
    if(!component){$('aa-component').disabled=true;return;}
    const meta=surface.components[component],values=componentSettings();
    host.append(button('Сбросить всю область',()=>{
      for(const key of meta.editable_fields)delete values[key];
      renderControls();changed();
    }));
    for(const [title,groupKeys] of Object.entries(groups)){
      const keys=groupKeys.filter(key=>meta.editable_fields.includes(key));
      if(!keys.length)continue;
      const details=node('details');
      details.open=title==='Фон';
      details.append(node('summary',title));
      if(title==='Изображение'&&['primary_avatar','secondary_avatar'].includes(component)){
        details.append(node('small','100% — базовый размер. В режиме заполнения значения ниже 100% не уменьшают изображение, чтобы не оставлять пустые края.'));
      }
      if(keys.includes('overlay_start')){
        details.append(node('small','Интенсивность задаёт непрозрачность линейно. Начало и конец — позиции перехода: до начала затенения нет, после конца достигается выбранная интенсивность. 0° — снизу вверх, 180° — сверху вниз.'));
      }
      if(keys.includes('background_saturation')){
        details.append(node('small','Насыщенность: 100% — исходные цвета, 0% — чёрно-белое фоновое изображение.'));
      }
      details.append(button('Сбросить группу',()=>{
        for(const key of keys)delete values[key];
        renderControls();changed();
      }));
      for(const key of keys){
        if(seed.fields[key][0]==='media')appendMediaControls(details,key,values);
        else details.append(settingControl(key,meta,values));
      }
      host.append(details);
    }
    selectPreview();
  }
  function appendMediaControls(parent,key,values){
    const image=key==='image_media_id';
    const urlKey=image?'image_url':'background_url';
    const choose=button('Загрузить / выбрать в Gallery',()=>pick(key,image?'appearance_avatars':surface.purpose));
    choose.disabled=!seed.gallery;
    const text=values[key]?'Media #'+values[key]:
      values[key]===null?tr('Изображение убрано','Image removed'):'Фон не переопределён';
    parent.append(node('small',text),choose,button('Убрать изображение',()=>{
      values[key]=null;delete values[urlKey];renderControls();changed();
    }),button('Вернуть исходное изображение',()=>{
      delete values[key];delete values[urlKey];renderControls();changed();
    }));
  }
  function settingControl(key,meta,values){
    const rule=seed.fields[key],type=rule[0],defaults=meta.defaults||{};
    const label=node('label',names[key]||key);
    const wrap=node('div',undefined,'aa-control-row');
    const input=node(type==='enum'?'select':'input');
    const output=node('output',values[key]==null?'Наследуется':numberLabel(values[key],rule));
    const avatarFit=key==='image_fit'&&['primary_avatar','secondary_avatar'].includes(component);
    const overlayField=key.startsWith('overlay_')&&key!=='overlay_mode';
    if(type==='enum'){
      input.append(new Option(localize('Наследовать'),''));
      for(const value of rule[1]){
        if(avatarFit&&value==='fill')continue;
        const option=new Option(key==='font_family'?(seed.fonts[value]||value):localize(enumLabels[value]||value),value);
        if(key==='font_family')option.style.fontFamily=seed.fonts[value]||'inherit';
        input.append(option);
      }
      const gradient=values.overlay_start!==undefined||values.overlay_end!==undefined?'linear':'uniform';
      input.value=avatarFit&&values[key]==='fill'?'cover':values[key]??defaults[key]??(key==='overlay_gradient'?gradient:'');
    }else{
      input.type=({color:'color',number:'range',url:'url'})[type]||'text';
      if(type==='text')input.maxLength=160;
      if(type==='number'){
        input.min=rule[1];input.max=rule[2];input.step=rule[3];
      }
      const overlayColor=values.overlay_mode==='lighten'?'#ffffff':'#000000';
      const fallback=type==='color'?(key==='overlay_color'?overlayColor:'#789abc'):
        type==='number'?(surface.field_defaults?.[key]??surface.overlay_defaults?.[key]??rule[1]):'';
      input.value=values[key]??defaults[key]??fallback;
    }
    if(key==='font_family')input.style.fontFamily=seed.fonts[input.value]||'inherit';
    input.disabled=overlayField&&values.overlay_mode==='none';
    input.dataset.setting=key;
    input.addEventListener('input',()=>{
      if(input.value==='')delete values[key];
      else values[key]=type==='number'?Number(input.value):input.value;
      if(type==='url')delete values[key==='image_url'?'image_media_id':'background_media_id'];
      const host=$('aa-field-groups');
      if(overlayField&&values.overlay_mode===undefined){
        values.overlay_mode=surface.overlay_defaults?.overlay_mode||'darken';
        const mode=host.querySelector('[data-setting=overlay_mode]');
        if(mode)mode.value=values.overlay_mode;
      }
      if(key==='overlay_start'||key==='overlay_end'){
        values.overlay_gradient='linear';
        const gradient=host.querySelector('[data-setting=overlay_gradient]');
        if(gradient)gradient.value='linear';
      }
      if(key==='overlay_mode'){
        for(const control of host.querySelectorAll('[data-setting^=overlay_]')){
          if(control!==input)control.disabled=input.value==='none';
        }
        const color=host.querySelector('[data-setting=overlay_color]');
        if(color&&!values.overlay_color)color.value=input.value==='lighten'?'#ffffff':'#000000';
      }
      if(key==='font_family')input.style.fontFamily=seed.fonts[input.value]||'inherit';
      if(type==='number')output.textContent=numberLabel(Number(input.value),rule);
      input.setAttribute('aria-invalid',String(!input.checkValidity()));
      changed();
    });
    const reset=button('↺',()=>{
      delete values[key];renderControls();changed();
      $('aa-field-groups').querySelector('[data-setting='+key+']')?.focus();
    });
    reset.setAttribute('aria-label',tr('Наследовать: ','Inherit ')+localize(names[key]||key));
    wrap.append(input);
    if(type==='number')wrap.append(output);
    wrap.append(reset);label.append(wrap);
    return label;
  }
  function pick(key,purpose){
    if(!window.AF_GalleryPicker)throw new Error(localize('Gallery picker недоступен. Проверьте разрешения и настройки Gallery.'));
    const current=component,opened=settings;
    window.AF_GalleryPicker.open(media=>{
      if(opened!==settings||$('aa-editor').hidden||$('aa-controls').inert)return;
      settings.components[current]||={};
      settings.components[current][key]=Number(media.media_id);
      delete settings.components[current][key==='image_media_id'?'image_url':'background_url'];
      renderControls();changed();
    },{purpose});
  }
  function renderCanvas(){if(!surface.canvas)return;const select=$('aa-canvas');select.replaceChildren(new Option(localize('Наследовать'),'inherit'));for(const [key,label]of Object.entries(seed.canvas_presets))select.append(new Option(label,key));select.value=settings.canvas?.preset||'inherit';const host=$('aa-canvas-fields');host.replaceChildren();host.hidden=!settings.canvas;for(const key of ['intensity','speed','density','opacity']){const label=node('label',({intensity:'Интенсивность',speed:'Скорость',density:'Плотность',opacity:'Непрозрачность'})[key]),input=node('input');input.type='range';input.min=0;input.max=100;input.value=settings.canvas?.[key]??50;input.addEventListener('input',()=>{if(settings.canvas){settings.canvas[key]=Number(input.value);changed();}});label.append(input);host.append(label);}}
  async function preview(){
    const seq=++previewSequence;
    let data;
    try{data=await api('preview',{settings_json:JSON.stringify(settings)});}
    catch(error){if(seq===previewSequence)throw error;return;}
    if(seq!==previewSequence)return;
    $('aa-preview-style').textContent=data.css;
    if(target==='postbit'&&typeof data.markup==='string'&&data.markup!==lastMarkup){
      const wasOpen=previewHost.querySelector('[data-atf-signature]')?.open;
      lastMarkup=data.markup;
      previewHost.innerHTML=data.markup;
      inertPreview();
      const signature=previewHost.querySelector('[data-atf-signature]');
      if(signature&&wasOpen)signature.open=true;
    }
    const root=previewRoot();
    if(root&&surface.canvas)window.afElementEffects?.setSurfaceAppearanceEffects?.(root,data.canvas);
    selectPreview();
  }
  function previewRoot(){return $('aa-studio-preview').querySelector(target==='postbit'?'.atf-post':target==='profile'?'.atf-profile':target==='sheet'?'.af-cs-page':'.aa-theme-preview');}
  function selectPreview(){
    const host=$('aa-studio-preview'),selector=selectors[component];
    host.querySelectorAll('[data-aa-selected]').forEach(el=>el.removeAttribute('data-aa-selected'));
    const el=selector?(selectedPreview&&host.contains(selectedPreview)&&selectedPreview.matches(selector)?selectedPreview:host.querySelector(selector)):previewRoot();
    const signature=el?.closest('[data-atf-signature]');
    if(signature)signature.open=true;
    if(target==='sheet'){
      const back=el?.closest('.af-cs-arpg-equip-card__face--back');
      host.querySelectorAll('.af-cs-arpg-equip-card').forEach(card=>card.classList.toggle('is-flipped',Boolean(back&&card.contains(back))));
    }
    const tab=target==='sheet'?el?.closest('[data-afcs-tab-content]'):null;
    if(tab){
      const tabs=tab.closest('[data-afcs-tabs]');
      const active=tab.dataset.afcsTabContent;
      tabs.querySelectorAll('[data-afcs-tab-content]').forEach(panel=>panel.classList.toggle('is-active',panel===tab));
      tabs.querySelectorAll('[data-afcs-tab]').forEach(button=>button.classList.toggle('is-active',button.dataset.afcsTab===active));
    }
    if(el)el.setAttribute('data-aa-selected','');
    $('aa-preview-area-status').textContent=selector&&!el?
      tr('Эта область отсутствует в текущем образце.','This area is absent from the current sample.'):'';

  }
  async function persist(draft){
    updateTitle();remember();
    const version=revision,wasId=id,title=$('aa-title').value,json=JSON.stringify(settings);
    $('aa-draft-status').textContent=tr('Сохранение…','Saving…');
    let data;
    try{
      data=await api(draft?'draft':(id?'save':'create'),{
        id,title,settings_json:json,...(rowRevision?{revision:rowRevision}:{}),...(id?{}:{create_key:createKey})
      });
    }catch(error){
      $('aa-draft-status').textContent=tr('Сохранение не выполнено. Локальная копия доступна.','Save failed. A local copy is available.');
      throw error;
    }
    id=data.id;rowRevision=data.revision;syncLocation();
    if(data.reused){
      // The previous request committed. Reopen the server copy before overwriting it.
      recovery=structuredClone(settings);
      rowRevision='0'.repeat(64);
      remember();forget(0);await reload();
      open(list.presets.find(row=>row.id===id));
      $('aa-draft-status').textContent=tr('Предыдущий запрос уже создал пресет. Доступна локальная копия.', 'The previous request already created this preset. A local copy is available.');
      return data;
    }
    if(!wasId)forget(0);
    $('aa-copy').disabled=!id||(!wasId&&list.slots.available<=1);
    if(!draft){baseline=readSettings(json);published=true;}
    if(version===revision){
      dirty=false;forget(id);
      $('aa-draft-status').textContent=draft?tr('Черновик сохранён','Draft saved'):tr('Пресет сохранён','Preset published');
    }else{remember();}
    return data;
  }
  function saveDraft(){return serial(async()=>{if(dirty)await persist(true);});}
  function runEditorAction(fn,transition=false){
    if(editorPending)return;
    editorPending=true;
    $('aa-controls').inert=transition;
    clearTimeout(timer);
    serial(fn).catch(showError).finally(()=>{
      editorPending=false;$('aa-controls').inert=false;
    });
  }
  $('aa-controls').addEventListener('submit',event=>{
    event.preventDefault();
    runEditorAction(async()=>{
      const result=await persist(false);
      if(result.reused)return;
      await reload();
      status(tr('Пресет сохранён. Для применения выберите его в списке.','Preset published. Apply it from the preset list.'));
    });
  });
  $('aa-save-draft').addEventListener('click',()=>runEditorAction(async()=>{if(dirty)await persist(true);}));
  $('aa-title').addEventListener('input',changed);$('aa-description').addEventListener('input',changed);
  function choose(key){
    component=key;selectedPreview=null;$('aa-component').value=key;
    syncLocation();renderControls();
  }
  $('aa-component').addEventListener('change',()=>choose($('aa-component').value));
  $('aa-canvas').addEventListener('change',()=>{
    if($('aa-canvas').value==='inherit')delete settings.canvas;
    else settings.canvas={preset:$('aa-canvas').value,intensity:50,speed:50,density:50,opacity:35,color:''};
    renderCanvas();changed();
  });
  $('aa-copy').addEventListener('click',()=>runEditorAction(async()=>{
    if(!id)return;
    if(dirty)await persist(true);
    const data=await api('clone',{id,title:copyTitle($('aa-title').value)});
    if(dirty)await persist(true);
    await reload();open(list.presets.find(row=>row.id===data.id));
  },true));
  function restoreControls(values){
    settings=structuredClone(values);const row=list.presets.find(row=>row.id===id);
    $('aa-title').value=settings.display_title||row?.title||tr('Новый пресет','New preset');
    $('aa-description').value=settings.description??row?.description??'';
    renderControls();renderCanvas();changed();
  }
  $('aa-reset').addEventListener('click',()=>runEditorAction(async()=>{
    if(!published){restoreControls(baseline);return;}
    const data=await api('discard_draft',{id,revision:rowRevision});
    rowRevision=data.revision;
    restoreControls(baseline);
    clearTimeout(timer);dirty=false;forget(id);recovery=null;$('aa-restore').hidden=true;
    $('aa-draft-status').textContent=tr('Восстановлена опубликованная версия','Published settings restored');
  },true));
  $('aa-restore').addEventListener('click',()=>{
    if(recovery&&confirm(tr('Заменить открытые настройки локальной копией?','Replace the open settings with the local copy?'))){
      restoreControls(recovery);recovery=null;$('aa-restore').hidden=true;
    }
  });
  $('aa-back').addEventListener('click',()=>runEditorAction(async()=>{
    if(dirty&&(await persist(true)).reused)return;
    await reload();
    clearTimeout(previewTimer);previewSequence++;
    $('aa-editor').hidden=true;$('aa-cards').hidden=false;syncLocation();
    $('aa-cards').querySelector('button')?.focus();
  },true));
  const mobileTabs=document.querySelectorAll('[data-aa-view]');
  mobileTabs.forEach(b=>b.addEventListener('click',()=>{
    document.querySelector('.aa-workbench').dataset.view=b.dataset.aaView;
    mobileTabs.forEach(tab=>tab.setAttribute('aria-pressed',String(tab===b)));
  }));
  const previewHost=$('aa-studio-preview');
  previewHost.addEventListener('click',event=>{
    const hit=event.target instanceof Element?event.target:event.target.parentElement;
    if(!hit)return;
    if(hit.closest('.atf-post__signature-toggle'))return;
    if(hit.closest('a, input, button, select, textarea')){event.preventDefault();event.stopPropagation();}
    // Walk the actual hit towards the root. More specific zones follow their containers in the registry.
    for(let el=hit;el&&el!==previewHost;el=el.parentElement){
      const match=Object.entries(selectors).reverse().find(([,selector])=>selector&&el.matches(selector));
      if(!match)continue;
      event.stopPropagation();choose(match[0]);selectedPreview=el;selectPreview();return;
    }
  },true);
  previewHost.addEventListener('submit',event=>event.preventDefault(),true);
  window.addEventListener('beforeunload',event=>{
    if(dirty){updateTitle();remember();event.preventDefault();event.returnValue='';}
  });
  $('aa-canvas-fieldset').hidden=!surface.canvas;
  const requestedComponent=new URLSearchParams(location.search).get('component');
  if(requestedComponent&&Object.hasOwn(selectors,requestedComponent))component=requestedComponent;
  $('aa-component').value=component||'';
  if(target==='profile')previewHost.setAttribute('data-af-element-effect-host','profile-page');
  if(target==='sheet'){
    previewHost.classList.add('af-aa-context--sheet','af-apui-surface-body');
    previewHost.setAttribute('data-af-element-effect-host','sheet');
    const dnd=previewHost.innerHTML;
    $('aa-sheet-model').hidden=!available;
    $('aa-preview-model').addEventListener('change',event=>{
      previewHost.innerHTML=event.target.value==='arpg'?$('aa-alternate-preview').innerHTML:dnd;
      selectedPreview=null;inertPreview();selectPreview();preview().catch(showError);
    });
  }
  function inertPreview(){
    previewHost.querySelectorAll('a,button,input,select,textarea').forEach(el=>{
      el.tabIndex=-1;
      if(el.matches('a'))el.removeAttribute('href');
      if(target!=='sheet'&&el.matches('button,input,select,textarea'))el.setAttribute('aria-disabled','true');
    });
    for(const el of previewHost.querySelectorAll('*')){
      for(const attribute of el.getAttributeNames()){
        if(attribute.startsWith('on')||attribute==='formaction'||attribute==='action')el.removeAttribute(attribute);
      }
    }
  }
  inertPreview();
  cards();
  const edit=Number(new URLSearchParams(location.search).get('edit'));if(edit&&available&&list) {const row=list.presets.find(row=>row.id===edit);if(row)open(row);}
})();
