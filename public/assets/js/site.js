// Mobile menu toggle
(function(){
  var btn=document.querySelector('.menu-btn'), nav=document.getElementById('site-nav');
  if(btn&&nav){btn.addEventListener('click',function(){var o=nav.classList.toggle('open');btn.setAttribute('aria-expanded',o?'true':'false');});}
  // Forms are not connected to a mail service yet: tell the visitor instead of pretending to send.
  document.querySelectorAll('form[data-not-connected]').forEach(function(f){
    f.addEventListener('submit',function(e){e.preventDefault();var s=f.querySelector('.form-status');
      if(s){s.textContent='This form is not connected yet. Please phone or email us for now.';}});
  });
})();
