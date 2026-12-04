document.querySelectorAll('form').forEach(form=>form.addEventListener('submit',()=>{
    const button=form.querySelector('button[type="submit"]');
    if(button&&!button.disabled){button.disabled=true;if(button.dataset.loadingLabel)button.textContent=button.dataset.loadingLabel;}
}));

document.querySelectorAll('[data-otp-input]').forEach(input=>{
    input.addEventListener('input',()=>{
        input.value=input.value.replace(/\D/g,'').slice(0,6);
    });
});

document.querySelectorAll('[data-resend-form]').forEach(form=>{
    const button=form.querySelector('[data-resend-button]');
    const label=document.querySelector('[data-resend-label]');
    if(!button||!label)return;

    let seconds=Math.max(0,Number.parseInt(form.dataset.resendSeconds||'0',10)||0);
    const render=()=>{
        button.disabled=seconds>0;
        label.textContent=seconds>0
            ?`Gửi lại mã sau ${String(Math.floor(seconds/60)).padStart(2,'0')}:${String(seconds%60).padStart(2,'0')}`
            :'Bạn có thể gửi mã mới.';
    };
    render();
    if(seconds>0){
        const timer=window.setInterval(()=>{
            seconds=Math.max(0,seconds-1);
            render();
            if(seconds===0)window.clearInterval(timer);
        },1000);
    }
});
