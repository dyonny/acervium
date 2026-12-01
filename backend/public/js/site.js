/* Acervium · site (landing): busca de demonstração (12 documentos fictícios, nada vem do banco) e formulário.
   Arquivo próprio, sem script inline (CSP estrita do sistema). */
(function(){
var docs=[
 {sec:"Educação",serie:"Contratos e aditivos",proc:"0142/2019",vol:"Vol. 2",pg:37,t:"Contrato de fornecimento de merenda escolar",s:"…fica contratada a empresa para o fornecimento de gêneros alimentícios destinados à merenda escolar das unidades da rede municipal, conforme cronograma de entrega…"},
 {sec:"Educação",serie:"Prestação de contas",proc:"0088/2021",vol:"Vol. 1",pg:12,t:"Prestação de contas do PNAE",s:"…recursos do Programa Nacional de Alimentação Escolar aplicados na aquisição da merenda escolar, com 30% da agricultura familiar…"},
 {sec:"Meio Ambiente",serie:"Licenciamento",proc:"0310/2020",vol:"Vol. 1",pg:4,t:"Licença ambiental de operação: olaria",s:"…concede licença ambiental de operação, com validade de quatro anos, condicionada ao plano de recuperação da área degradada…"},
 {sec:"Meio Ambiente",serie:"Licenciamento",proc:"0157/2022",vol:"Vol. 1",pg:9,t:"Licença ambiental prévia: posto de combustível",s:"…o requerente apresentou estudo de impacto de vizinhança e solicita licença ambiental prévia para instalação de posto…"},
 {sec:"Administração",serie:"Recursos humanos",proc:"0004/2018",vol:"Vol. 3",pg:211,t:"Folha de pagamento: dezembro de 2018",s:"…resumo da folha de pagamento dos servidores efetivos e contratados, competência dezembro de 2018, com 13º salário…"},
 {sec:"Finanças",serie:"Convênios",proc:"0219/2017",vol:"Vol. 1",pg:2,t:"Convênio com o Estado para transporte escolar",s:"…celebram o presente convênio para o transporte escolar dos alunos da zona rural, com contrapartida do município…"},
 {sec:"Saúde",serie:"Convênios",proc:"0071/2020",vol:"Vol. 2",pg:58,t:"Convênio para reforma da UBS do povoado",s:"…termo de convênio para reforma e ampliação da Unidade Básica de Saúde, com prestação de contas em 120 dias…"},
 {sec:"Obras",serie:"Licitações",proc:"0233/2021",vol:"Vol. 4",pg:144,t:"Concorrência: pavimentação de vias urbanas",s:"…medição da segunda etapa da pavimentação em bloquete das vias do bairro, conforme planilha orçamentária…"},
 {sec:"Obras",serie:"Contratos e aditivos",proc:"0233/2021",vol:"Vol. 5",pg:7,t:"Aditivo de prazo da pavimentação",s:"…prorroga por noventa dias o prazo de execução da pavimentação, em razão do período chuvoso…"},
 {sec:"Assistência Social",serie:"Benefícios",proc:"0012/2023",vol:"Vol. 1",pg:31,t:"Concessão de benefício eventual",s:"…defere a concessão de benefício eventual por situação de vulnerabilidade temporária, após parecer da equipe técnica…"},
 {sec:"Agricultura",serie:"Programas",proc:"0045/2022",vol:"Vol. 1",pg:18,t:"Distribuição de sementes a agricultores",s:"…relação dos agricultores familiares beneficiados com sementes de milho e feijão, safra 2022…"},
 {sec:"Administração",serie:"Recursos humanos",proc:"0119/2016",vol:"Vol. 1",pg:6,t:"Posse de servidores aprovados em concurso",s:"…termo de posse dos candidatos aprovados no concurso público, para os cargos de professor e agente administrativo…"}
];
var totalPages=1284560;
document.getElementById('count-all').textContent=totalPages.toLocaleString('pt-BR')+' páginas';
function norm(x){return x.normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase();}
function esc(x){return x.replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function hl(text,terms){
  var out=esc(text); if(!terms.length) return out;
  var n=norm(out), marks=[];
  terms.forEach(function(t){var i=0;while((i=n.indexOf(t,i))>-1){marks.push([i,i+t.length]);i+=t.length;}});
  marks.sort(function(a,b){return a[0]-b[0]});
  var res='',last=0;marks.forEach(function(m){if(m[0]<last)return;res+=out.slice(last,m[0])+'<mark>'+out.slice(m[0],m[1])+'</mark>';last=m[1];});
  return res+out.slice(last);
}
var q=document.getElementById('q'),list=document.getElementById('results'),meta=document.getElementById('meta');
function run(){
  var t0=performance.now();
  var terms=norm(q.value).split(/\s+/).filter(function(x){return x.length>1});
  var hits=docs.map(function(d){var hay=norm(d.t+' '+d.s+' '+d.sec+' '+d.serie);var sc=0;terms.forEach(function(t){if(hay.indexOf(t)>-1)sc++;});return [sc,d];})
    .filter(function(x){return terms.length&&x[0]===terms.length}).map(function(x){return x[1]});
  var ms=Math.max(1,performance.now()-t0);
  if(!terms.length){meta.textContent='Digite uma palavra que esteja escrita no documento.';list.innerHTML='';return;}
  meta.textContent=hits.length?(hits.length+(hits.length>1?' documentos encontrados':' documento encontrado')+' em '+(ms/1000).toLocaleString('pt-BR',{maximumFractionDigits:3})+' s'):'';
  if(!hits.length){list.innerHTML='<li class="empty">Nada com esses termos na demonstração. Tente "convênio" ou "licença ambiental".</li>';return;}
  list.innerHTML=hits.map(function(d){return '<li><div class="path"><b>'+esc(d.sec)+'</b> › '+esc(d.serie)+' › Processo '+d.proc+' › '+d.vol+', folha '+d.pg+'</div><div class="title">'+hl(d.t,terms)+'</div><div class="snip">'+hl(d.s,terms)+'</div><span class="seal">Certificado pelo Decreto 10.278/2020</span></li>';}).join('');
}
q.addEventListener('input',run);
document.querySelectorAll('.chips button').forEach(function(b){b.addEventListener('click',function(){q.value=b.textContent;run();q.focus();});});
document.getElementById('qform').addEventListener('submit',function(e){e.preventDefault();run();});
run();

// Formulário de proposta: POST /proposta sem recarregar. Sem JS, o mesmo formulário funciona pelo envio normal.
var form=document.getElementById('cform'),situacao=document.getElementById('cform-status'),enviando=false;
var campos=['nome','cargo','orgao','uf','email','whatsapp','tamanho','mensagem','consentimento'];
function limparErros(){
  campos.forEach(function(c){var el=form.elements[c],p=document.getElementById('erro-'+c);
    if(el){el.removeAttribute('aria-invalid');el.removeAttribute('aria-describedby');}
    if(p){p.textContent='';p.hidden=true;}});
}
function mostrarErros(erros){
  var primeiro=null;
  campos.forEach(function(c){var el=form.elements[c],p=document.getElementById('erro-'+c);
    if(!erros||!erros[c]||!el||!p)return;
    p.textContent=erros[c][0];p.hidden=false;el.setAttribute('aria-invalid','true');el.setAttribute('aria-describedby','erro-'+c);
    if(!primeiro)primeiro=el;});
  return primeiro;
}
// Conferência rápida antes de enviar (mesmas mensagens do PropostaController). O servidor valida tudo de novo.
var mensagensLocais={nome:'Preencha o nome.',orgao:'Preencha a prefeitura ou órgão.',email:'Informe um e-mail válido, como nome@prefeitura.gov.br.',consentimento:'Para enviarmos a proposta, marque que concorda com o uso dos seus dados.'};
function validarLocal(){
  var erros={},algum=false;
  campos.forEach(function(c){var el=form.elements[c];
    if(el&&el.willValidate&&!el.checkValidity()){erros[c]=[mensagensLocais[c]||'Confira este campo.'];algum=true;}});
  return algum?erros:null;
}
function aviso(texto,tipo){situacao.textContent=texto;if(tipo)situacao.setAttribute('data-tipo',tipo);else situacao.removeAttribute('data-tipo');}
var falhaGeral='Não foi possível enviar agora. Tente de novo em instantes ou escreva para contato@acervium.com.br.';
form.addEventListener('submit',function(e){
  e.preventDefault();
  if(enviando)return;
  limparErros();
  var locais=validarLocal();
  if(locais){var p=mostrarErros(locais);aviso('Confira os campos destacados.','erro');if(p)p.focus();return;}
  enviando=true;
  var botao=form.querySelector('button[type="submit"]');botao.disabled=true;botao.setAttribute('aria-busy','true');
  aviso('Enviando…');
  fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}})
    .then(function(r){return r.json().catch(function(){return {};}).then(function(d){return {r:r,d:d};});})
    .then(function(x){
      if(x.r.ok){form.reset();aviso(x.d.mensagem||'Pedido enviado. Respondemos em até 2 dias úteis.','ok');return;}
      if(x.r.status===422){var p=mostrarErros(x.d.erros);aviso(x.d.mensagem||'Confira os campos destacados.','erro');if(p)p.focus();return;}
      if(x.r.status===419){aviso('A página ficou aberta por muito tempo. Recarregue a página e envie de novo.','erro');return;}
      aviso(x.d.mensagem||falhaGeral,'erro');
    })
    .catch(function(){aviso(falhaGeral,'erro');})
    .then(function(){enviando=false;botao.disabled=false;botao.removeAttribute('aria-busy');});
});
})();
