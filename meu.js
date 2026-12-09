$(document).ready(function () {

    // Auto-login check when remember_device_token is present in browser Local Storage
    if ($('#loginForm').length > 0) {
        const token = localStorage.getItem('remember_device_token');
        if (token) {
            $('body').append('<div id="autoLoginOverlay" style="position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(255,255,255,0.9); z-index:9999; display:flex; justify-content:center; align-items:center; flex-direction:column;">' +
                             '<div class="preloader-wrapper big active">' +
                             '<div class="spinner-layer spinner-blue-only">' +
                             '<div class="circle-clipper left"><div class="circle"></div></div>' +
                             '<div class="gap-patch"><div class="circle"></div></div>' +
                             '<div class="circle-clipper right"><div class="circle"></div></div>' +
                             '</div></div>' +
                             '<p style="margin-top:20px; font-weight:bold; color:#1565c0; font-family:sans-serif;">Entrando automaticamente...</p></div>');
            
            $.ajax({
                url: 'metodo.php?metodo=loginComToken',
                method: 'POST',
                data: { token: token },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        window.location.reload();
                    } else {
                        localStorage.removeItem('remember_device_token');
                        $('#autoLoginOverlay').remove();
                    }
                },
                error: function() {
                    $('#autoLoginOverlay').remove();
                }
            });
        }
    }

    if (window.screen.orientation.type.includes("portrait")) {
        console.log("Monitor na orientação vertical");
        // Remove a classe "container" e adiciona o atributo "data-custom" ao elemento
        $(".container").removeClass("container").addClass("exContainer");

    } else {
        console.log("Monitor na orientação horizontal");
        $(".exContainer").removeClass("exContainer").addClass("container");
    }

    if (window.innerHeight > window.innerWidth) {
        console.log("Monitor na orientação vertical");
        $(".container").removeClass("container").addClass("exContainer");
    } else {
        console.log("Monitor na orientação horizontal");
        $(".exContainer").removeClass("exContainer").addClass("container");
    }


    $('select').formSelect();
    $('.modal').modal();
    initMaterialboxed();
    $('.chips').chips();
    $('.sidenav').sidenav();

    // Feedback Visual Instantâneo: Top Progress Bar & Full Skeleton Overlay para links do Menu / Sidenav
    $(document).on('click', 'a[href*="livroDeOcorrencias"], .sidenav a, nav a', function (e) {
        const href = $(this).attr('href');
        if (!href || href === '#' || href.startsWith('javascript:')) return;

        // 1. Barra de Progresso Topo (Vercel Style)
        let $topLoader = $('#vds-top-loader');
        if (!$topLoader.length) {
            $('body').append('<div id="vds-top-loader" style="position:fixed; top:0; left:0; height:4px; width:0%; background:linear-gradient(90deg, #0d6efd, #0dcaf0, #6f42c1, #0d6efd); background-size:200% 100%; z-index:999999; box-shadow:0 0 14px rgba(13,110,253,0.9); transition:width 0.35s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.4s ease; pointer-events:none;"></div>');
            $topLoader = $('#vds-top-loader');
        }
        $topLoader.css({ width: '25%', opacity: 1 });
        setTimeout(() => $topLoader.css('width', '65%'), 150);
        setTimeout(() => $topLoader.css('width', '90%'), 400);

        // 2. Se o link for para Ocorrências VDS, exibe o Esqueleto exclusivamente na área de Conteúdo (<main>)
        if (href.indexOf('livroDeOcorrencias') !== -1) {
            const $main = $('main');
            if ($main.length > 0) {
                $main.css('position', 'relative');
            }

            if ($('#vds-content-skeleton-overlay').length === 0) {
                const skeletonHtml = `
                    <div id="vds-content-skeleton-overlay" style="position:absolute; top:0; left:0; width:100%; min-height:calc(100vh - 70px); background:#f8f9fa; z-index:99; padding:20px; display:flex; flex-direction:column; gap:15px; box-sizing:border-box;">
                        <style>
                            @keyframes vds-shimmer-pulse-g { 0% { background-position: -200% 0; } 100% { background-position: 200% 0; } }
                            .vds-sk-g { background: linear-gradient(90deg, #eef0f3 25%, #dbe0e6 37%, #eef0f3 63%) !important; background-size: 200% 100% !important; animation: vds-shimmer-pulse-g 1.4s ease-in-out infinite !important; border-radius:6px; }
                        </style>
                        <div style="background:#fff; padding:12px 20px; border-radius:8px; border:1px solid #e0e0e0; display:flex; justify-content:space-between; align-items:center;">
                            <div class="vds-sk-g" style="height:32px; width:240px;"></div>
                            <div style="display:flex; gap:10px;">
                                <div class="vds-sk-g" style="height:32px; width:120px;"></div>
                                <div class="vds-sk-g" style="height:32px; width:140px;"></div>
                            </div>
                        </div>
                        <div style="display:flex; gap:15px; flex:1; min-height:550px;">
                            <div style="width:28%; background:#fff; border-radius:8px; border:1px solid #e0e0e0; padding:15px; display:flex; flex-direction:column; gap:12px;">
                                <div class="vds-sk-g" style="height:36px; width:100%;"></div>
                                <div class="vds-sk-g" style="height:65px; width:100%;"></div>
                                <div class="vds-sk-g" style="height:65px; width:100%;"></div>
                                <div class="vds-sk-g" style="height:65px; width:100%;"></div>
                                <div class="vds-sk-g" style="height:65px; width:100%;"></div>
                                <div class="vds-sk-g" style="height:65px; width:100%;"></div>
                            </div>
                            <div style="flex:1; background:#efeae2; border-radius:8px; border:1px solid #e0e0e0; padding:20px; display:flex; flex-direction:column; gap:16px;">
                                <div class="vds-sk-g" style="height:55px; width:100%;"></div>
                                <div class="vds-sk-g" style="height:110px; width:65%;"></div>
                                <div class="vds-sk-g" style="height:90px; width:58%; margin-left:auto;"></div>
                                <div class="vds-sk-g" style="height:85px; width:52%; margin-left:auto;"></div>
                                <div class="vds-sk-g" style="height:45px; width:100%; margin-top:auto;"></div>
                            </div>
                        </div>
                    </div>
                `;
                if ($main.length > 0) {
                    $main.append(skeletonHtml);
                } else {
                    $('body').append(skeletonHtml);
                }
            } else {
                $('#vds-content-skeleton-overlay').show();
            }
        }
    });
    $('#listaRecursos').DataTable({
        searching: false, // Oculta o campo de busca
        paging: false, // Desativa a paginação
        select: true,
        "order": [
            [2, 'desc'], // Ordenação inicial pela primeira coluna em ordem ascendente
            [3, 'desc']
        ],
        dom: '<"top"fl>rt<"bottom"ip><"clear">',
        language: {
            url: "datatable_br.json"
        }
    });
    if ($('#listaSolucoes').is('table')) {
        $('#listaSolucoes').DataTable({
            searching: true, // Oculta o campo de busca
            paging: false, // Desativa a paginação
            "order": [
                [1, 'desc'],
                [0, 'asc']
            ],
            pageLength: 25,
            "lengthMenu": [[10, 25, 50, 100, -1], [10, 25, 50, 100, "Tudo"]], // permite listar todos os itens
            dom: '<"top"lf>rt<"bottom"ip><"clear">',
            language: {
                url: "datatable_br.json"
            },
            initComplete: function () {
                // Adiciona estilo para posicionar a caixa de pesquisa à esquerda
                $('.dataTables_filter').css('text-align', 'left');

                // Ajusta a altura das linhas após a inicialização
                $('.dataTables_filter tbody tr').css('height', '5px');
            }
        });
    }

    $('#avatar').on('change', function () {
        var file = $(this)[0].files[0]; // Obtém o arquivo selecionado

        // if (file) {
        // var reader = new FileReader();
        // reader.onload = function(e) {
        // var base64Data = e.target.result.split(',')[1]; // Remove o cabeçalho de data URI
        // $('#updateThisUser').data('avatar', base64Data); // Armazena a base64 nos dados do formulário
        // };
        // reader.readAsDataURL(file); // Lê o arquivo como data URL
        // }
    });

    var $popup = $('#popup');
    var $popupContent = $('#popup-content');

    $('.recurso').on('mouseenter', function () {
        var data = {
            "numero": $(this).data('numero'),
            "status": $(this).data('status'),
            "cobranca": $(this).data('cobranca'),
            "obs": $(this).data('obs'),
            "assunto": $(this).data('assunto'),
            "tipo": $(this).data('tipo'),
            "data_envio": $(this).data('data_envio'),
            "data_email": $(this).data('data_email'),
            "data_ocorrido": $(this).data('data-ocorrido'),
        };

        var content = '<h5>Informações Adicionais</h5>' +
            '<p>Número: ' + data.numero + '</p>' +
            '<p>Tipo: ' + data.tipo + '</p>' +
            '<p>Status: ' + data.status + '</p>' +
            '<p>Cobrança: ' + data.cobranca + '</p>' +
            '<p>Observações: ' + data.obs + '</p>' +
            '<p>Assunto: ' + data.assunto + '</p>' +
            '<p>Data de Email: ' + data.data_email + '</p>' +
            '<p>Data de Envio: ' + data.data_envio + '</p>' +
            '<p>Data de Ocorrência: ' + data.data_ocorrido + '</p>';

        $popupContent.html(content);

        $popup.css({
            display: 'block',
            left: $(this).offset().left + 'px',
            top: ($(this).offset().top - $popup.height() * 1.38) + 'px'
        });

    });

    $('.recurso').on('mouseleave', function () {
        $popup.css('display', 'none');
    });

});

$(document).on('click', '.edit-user', function () {
    const userId = $(this).attr('userid-data');

    // Carrega os dados do usuário via AJAX
    $.ajax({
        url: 'metodo.php?metodo=carregarUsuario&id=' + userId,
        method: "GET",
        success: function (response) {
            try {
                const usuario = JSON.parse(response);
                console.log(usuario);

                // Localiza o formulário de edição e preenche os campos
                const $form = $('#formEditUser');

                $form.find('#edit_id').val(usuario.id);
                $form.find('#edit_nome').val(usuario.nome);
                $form.find('#edit_email').val(usuario.email);
                $form.find('#edit_unidade').val(usuario.unidade);

                // Para o campo de status (select)
                $form.find('#edit_status').val(usuario.status ? '1' : '0');
                $form.find('select').formSelect(); // Atualiza o select do Materialize

                // Limpa o campo de senha (opcional)
                $form.find('#edit_senha').val('');

                // Abre o modal (ajuste conforme sua implementação de modal)
                $('#modalEditarUsuario').modal('open');

            } catch (e) {
                console.error("Erro ao parsear resposta:", e, response);
                M.toast({ html: 'Erro ao carregar usuário', classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus, errorThrown);
            M.toast({ html: 'Erro ao carregar usuário', classes: 'rounded red' });
        }
    });
});

$(document).on('click', '#salvarEdicao', function () {
    const metodo = "editarUsuario";
    const formElement = document.getElementById('formEditUser');
    const formData = new FormData();

    // Adiciona campos manualmente, exceto avatar
    formData.append('id', $('#edit_id').val());
    formData.append('nome', $('#edit_nome').val());
    formData.append('email', $('#edit_email').val());
    formData.append('senha', $('#edit_senha').val());
    formData.append('unidade', $('#edit_unidade').val());
    formData.append('status', $('#edit_status').val());

    // Se um novo arquivo foi selecionado, adiciona ao FormData
    const avatarInput = document.getElementById('edit_avatar'); // Novo campo <input type="file" name="avatar" id="edit_avatar">
    if (avatarInput.files.length > 0) {
        formData.append('avatar', avatarInput.files[0]);
    }

    $.ajax({
        url: 'metodo.php?metodo=' + metodo,
        method: "POST",
        data: formData,
        contentType: false,
        processData: false,
        dataType: 'json',
        success: function (response) {
            if (response.success) {
                M.toast({ html: 'Alterações salvas com sucesso!', classes: 'rounded green' });
                setTimeout(function () {
                    location.reload();
                }, 1500);
            } else {
                M.toast({ html: response.error || 'Erro ao salvar alterações', classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            M.toast({ html: 'Erro ao salvar alterações', classes: 'rounded red' });
        }
    });
});



$(document).on('click', '#novoUsuario', function () { // Inserir novo Usuário
    let metodo = "novoUsuario";
    const formData = $("#formNewUser").serializeArray();
    console.log(formData);

    // Realizar a solicitação GET para obter os dados desejados
    let url = 'metodo.php?metodo=' + metodo;
    $.ajax({
        url: url,
        method: "POST", // Defina o método como POST
        data: formData, // Adicione o objeto 'data' aqui
        success: function (responseData) {
            M.toast({ html: responseData, classes: 'rounded' });
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            console.log("Detalhes do erro: " + errorThrown);
        }
    });
});

$(document).on('click', '#newRecurso', function () { // Inserir novo Usuário
    let metodo = "novoRecurso";
    const formData = $("#formNewRecurso").serializeArray();
    console.log(formData);

    // Verificar se os campos obrigatórios estão preenchidos
    let camposObrigatorios = ["unidade", "bloco", "numero", "fase", "data"]; // Adicione aqui os nomes dos campos obrigatórios

    let camposVazios = camposObrigatorios.filter(function (campo) {
        return formData.find(function (item) {
            return item.name === campo && item.value === "";
        });
    });

    if (camposVazios.length > 0) {
        // Exibir um toast informando que os campos obrigatórios não foram preenchidos
        M.toast({ html: 'Por favor, preencha todos os campos obrigatórios.', classes: 'rounded red' });
        return; // Impedir o envio da solicitação AJAX
    }

    // Realizar a solicitação GET para obter os dados desejados
    let url = 'metodo.php?metodo=' + metodo;
    $.ajax({
        url: url,
        method: "POST", // Defina o método como POST
        data: formData, // Adicione o objeto 'data' aqui
        success: function (responseData) {
            M.toast({ html: responseData, classes: 'rounded' });
            window.location.href = "index.php";
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            console.log("Detalhes do erro: " + errorThrown);
        }
    });
});

$(document).on('click', '#testeEnvioParecer', function () {
    // Adiciona um prompt de confirmação
    const userConfirmation = window.confirm("Nesse teste, o e-mail será enviado para o endereço do usuário logado. Você deseja continuar?");

    // Verifica se o usuário confirmou
    if (userConfirmation) {
        const mimeContent = $("#mime").text();

        let url = 'gmail/sendMailParecer.php';
        $.ajax({
            url: url,
            method: "POST",
            data: {
                mime: mimeContent
            },
            success: function (responseData) {
                M.toast({ html: responseData, classes: 'rounded' });
                $("#mime").text(responseData);
            },
            error: function (jqXHR, textStatus, errorThrown) {
                console.log("Erro na solicitação AJAX: " + textStatus);
                console.log("Detalhes do erro: " + errorThrown);
            }
        });
    } else {
        // Se o usuário não confirmou, você pode fazer alguma coisa aqui, ou apenas retornar
        console.log("Operação cancelada pelo usuário.");
    }
});

$(document).on('click', '#EnviaRelatorioJuridico', function () {
    // Adiciona um prompt de confirmação
    const userConfirmation = window.confirm("Será enviado relatório de notificações com o Conselho. Você deseja continuar?");

    // Verifica se o usuário confirmou
    if (userConfirmation) {
        const mimeContent = $("#mime").html();

        let url = 'gmail/sendMailParecer.php';
        $.ajax({
            url: url,
            method: "POST",
            data: {
                mime: mimeContent
            },
            success: function (responseData) {
                M.toast({ html: responseData, classes: 'rounded' });
                $("#mime").text(responseData);
            },
            error: function (jqXHR, textStatus, errorThrown) {
                console.log("Erro na solicitação AJAX: " + textStatus);
                console.log("Detalhes do erro: " + errorThrown);
            }
        });
    } else {
        // Se o usuário não confirmou, você pode fazer alguma coisa aqui, ou apenas retornar
        console.log("Operação cancelada pelo usuário.");
    }
});

$(document).on('click', '#finalizaEnviaParecer', function () {
    // Adiciona um prompt de confirmação
    const userConfirmation = window.confirm("Será enviado o parecer abaixo por email para o endereço cadastrado no recurso, com cópia para o síndico e cópia oculta para a soluções. Depois disso, o status será ajustado para finalizado, não será mais possível editar este parecer. A fase do recurso também será alterada para 'Concluido'. Você deseja continuar?");

    // Verifica se o usuário confirmou
    if (userConfirmation) {
        const mimeContent = $("#mime").text();
        const idParecer = $(this).attr("idparecer");

        let url = 'gmail/sendMailParecer.php';
        $.ajax({
            url: url,
            method: "POST",
            data: {
                mime: mimeContent
            },
            success: function (responseData) {
                // console.log(responseData);
                try {
                    const responseJson = JSON.parse(responseData);
                    console.log(responseJson);

                    // Verifica se a resposta possui um 'mailId'
                    if (responseJson.id) {
                        // Se 'mailId' existe, realizar a segunda chamada
                        const mailId = responseJson.id;

                        $.ajax({
                            url: 'metodo.php?metodo=finalizaParecer',
                            method: 'POST',
                            data: {
                                id_parecer: idParecer,
                                mailId: mailId
                            },
                            dataType: 'json',
                            success: function (finalizaResponse) {
                                // Verifica se a resposta da segunda chamada é bem sucedida
                                if (finalizaResponse && finalizaResponse.success) {
                                    // Se sucesso, atualiza a página
                                    location.reload();
                                } else {
                                    // Exibe um toast informando que algo deu errado
                                    M.toast({ html: 'Erro ao finalizar o parecer.', classes: 'rounded red' });
                                }
                            },
                            error: function (jqXHR, textStatus, errorThrown) {
                                console.log("Erro na segunda solicitação AJAX: " + textStatus);
                                console.log("Detalhes do erro: " + errorThrown);
                                // Exibe um toast informando que algo deu errado
                                M.toast({ html: 'Erro ao finalizar o parecer.', classes: 'rounded red' });
                            }
                        });
                    } else {
                        // Se 'mailId' não existe, exibe um toast informando que algo deu errado
                        M.toast({ html: 'Erro ao enviar o e-mail. Resposta inválida.', classes: 'rounded' });
                    }
                } catch (error) {
                    // Exibe um toast informando que algo deu errado ao analisar a resposta JSON
                    M.toast({ html: 'Erro ao analisar a resposta JSON.', classes: 'rounded' });
                    console.log("Erro ao analisar a resposta JSON: " + error);
                }
            },
            error: function (jqXHR, textStatus, errorThrown) {
                console.log("Erro na primeira solicitação AJAX: " + textStatus);
                console.log("Detalhes do erro: " + errorThrown);
                // Exibe um toast informando que algo deu errado
                M.toast({ html: 'Erro ao enviar o e-mail.', classes: 'rounded' });
            }
        });
    } else {
        // Se o usuário não confirmou, você pode fazer alguma coisa aqui, ou apenas retornar
        console.log("Operação cancelada pelo usuário.");
    }
});

$(document).on('click', '#btnAlterarParecer', function () { // Enviar e-mail
    $("#previaPDF").hide();
    $("#formParecer").removeClass("hide");
    $(this).remove();
    $("#testeEnvioParecer").remove();
    $("#finalizaEnviaParecer").remove();

});

$(document).on('click', '#btnSalvarParecer', function () { // Enviar e-mail
    let formData = $("#formParecer form").serializeArray();
    console.log(formData);

    $.ajax({
        url: "metodo.php?metodo=editaParecer",
        method: "POST", // Defina o método como POST
        data: formData,
        dataType: 'json',
        success: function (responseData) {
            if (responseData.success) {
                M.toast({ html: 'Parecer salvo com sucesso!', classes: 'rounded green' });
                window.location.reload();
            } else {
                M.toast({ html: responseData.error || 'Erro ao salvar o parecer.', classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            console.log("Detalhes do erro: " + errorThrown);
        }
    });

});

$(document).on('click', '#btnAjudaIA', function () {
    const btn = $(this);
    const rec = btn.attr('data-rec');

    if (!rec) {
        M.toast({ html: 'Erro: Código do recurso não encontrado no botão.', classes: 'rounded red' });
        return;
    }

    // Colocar botão em estado de carregamento
    btn.addClass('disabled').html('<i class="material-icons left">hourglass_empty</i>Gerando...');
    M.toast({ html: 'A IA está analisando o caso e redigindo as sugestões...', classes: 'rounded blue', displayLength: 4000 });

    $.ajax({
        url: 'metodo.php?metodo=sugerirParecerIA',
        method: 'POST',
        data: { rec: rec },
        dataType: 'json',
        success: function (response) {
            if (response.success && response.suggestions) {
                const sug = response.suggestions;
                
                // Preenche os campos do formulário
                if (sug.assunto) $('#assunto').val(sug.assunto);
                if (sug.notificacao) $('#notificacao').val(sug.notificacao);
                if (sug.analise) $('#analise').val(sug.analise);
                if (sug.resultado) $('#resultado').val(sug.resultado);
                if (sug.conclusao) $('#conclusao').val(sug.conclusao);

                // Atualizar labels do Materialize e redimensionar textareas
                M.updateTextFields();
                $('#formParecer textarea').each(function () {
                    M.textareaAutoResize($(this));
                });

                const origem = response.provedor ? (response.provedor + (response.modelo ? ' · ' + response.modelo : '')) : '';
                let info = $('#iaOrigemInfo');
                if (!info.length) {
                    info = $('<span id="iaOrigemInfo" class="chip purple lighten-5 purple-text text-darken-2" style="margin-left: 10px; vertical-align: middle;"></span>');
                    btn.after(info);
                }
                if (origem) {
                    info.empty().append($('<i class="material-icons" style="font-size: 16px; vertical-align: middle; margin-right: 4px;">psychology</i>')).append(document.createTextNode('Gerado por ' + origem)).show();
                } else {
                    info.hide();
                }

                M.toast({ html: 'Sugestão da IA aplicada com sucesso!' + (origem ? '<br><small>Provedor/modelo: ' + $('<div>').text(origem).html() + '</small>' : ''), classes: 'rounded green', displayLength: 6000 });
            } else {
                M.toast({ html: 'Erro da IA: ' + (response.error || 'Erro desconhecido'), classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.error('Erro na solicitação AJAX da IA:', textStatus, errorThrown);
            M.toast({ html: 'Erro de comunicação com o servidor.', classes: 'rounded red' });
        },
        complete: function () {
            // Restaurar estado original do botão
            btn.removeClass('disabled').html('<i class="material-icons left">psychology</i>Ajuda da IA');
        }
    });
});


$(document).on('click', '#logon', function () { // Logar Usuario
    let metodo = "logon";
    const formData = $("#loginForm").serializeArray();
    console.log(formData);

    // Realizar a solicitação GET para obter os dados desejados
    let url = 'metodo.php?metodo=' + metodo;
    $.ajax({
        url: url,
        method: "POST", // Defina o método como POST
        data: formData, // Adicione o objeto 'data' aqui
        success: function (responseData) {
            const cleanResponse = responseData.trim();
            if (cleanResponse.startsWith("ok")) {
                const parts = cleanResponse.split('|');
                if (parts.length > 1) {
                    localStorage.setItem('remember_device_token', parts[1].trim());
                } else {
                    localStorage.removeItem('remember_device_token');
                }
                M.toast({ html: 'Login realizado!', classes: 'rounded green' });
                window.location.reload();
            } else {
                M.toast({ html: responseData, classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            console.log("Detalhes do erro: " + errorThrown);
        }
    });
});

$(document).on('click', '#logout', function () { // DesLogar Usuario
    let metodo = "logout";
    const token = localStorage.getItem('remember_device_token') || '';

    // Realizar a solicitação GET para obter os dados desejados com o token
    let url = 'metodo.php?metodo=' + metodo + '&token=' + encodeURIComponent(token);
    $.ajax({
        url: url,
        method: "GET",
        success: function (responseData) {
            localStorage.removeItem('remember_device_token');
            window.location.reload();
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            console.log("Detalhes do erro: " + errorThrown);
        }
    });
});

$(document).on('click', '#comentar', function () { // Inserir mensagem no Recurso
    let metodo = "novoComentario";
    let idRec = $('#idRecurso').attr('idRec');
    const formElement = document.getElementById('postMessageForm');
    const formData = new FormData(formElement);
    formData.append('id_recurso', idRec);

    $.ajax({
        url: 'metodo.php?metodo=' + metodo,
        method: "POST",
        data: formData,
        contentType: false,
        processData: false,
        success: function (responseData) {
            if (responseData.trim() === "ok") {
                M.toast({ html: "Comentário enviado!", classes: 'rounded green' });
                window.location.reload();
            } else {
                M.toast({ html: responseData, classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            M.toast({ html: 'Erro na solicitação', classes: 'rounded red' });
        }
    });
});

$(document).on('click', '.editComment', function () { 
    let id = $(this).attr("comment");
    let comentario = $(this).closest(".comment-card, li.collection-item").find(".mensagem-texto, p").html();
    comentario = comentario ? comentario.trim().replace(/<br\s*\/?>/gi, "\n") : "";
    
    $("#messageTextComment").val(comentario);
    $("#editMessageId").val(id);

    let textarea = $("#messageTextComment")[0];
    if (textarea) {
        textarea.style.height = "auto";
        textarea.style.height = textarea.scrollHeight + "px";
    }
    
    // Buscar anexos existentes
    $("#existingAttachmentsComment").html('<p class="center">Carregando anexos...</p>');
    $.ajax({
        url: "metodo.php?metodo=getComentarioAnexos",
        method: "POST",
        data: { id_mensagem: id },
        success: function (res) {
            const anexos = JSON.parse(res);
            let html = "";
            if (anexos.length > 0) {
                anexos.forEach(ax => {
                    html += `
                    <div class="chip" id="anexo_msg_${ax.id}">
                        <i class="material-icons left tiny">attach_file</i>
                        ${ax.nome_arquivo}
                        <i class="close_anexo_mensagem material-icons right" style="cursor:pointer; font-size: 1.2rem; margin-left:8px" idanexo="${ax.id}">close</i>
                    </div>`;
                });
            } else {
                html = "<p class='grey-text' style='padding-left:10px; font-size:0.8rem'>Nenhum anexo prévio.</p>";
            }
            $("#existingAttachmentsComment").html(html);
        }
    });

    // Limpar o arquivo anterior do campo caso exista
    $("#editMessageForm").find(".file-path").val("");
    $("#editMessageForm").find("input[type=file]").val("");
});

$(document).on('click', '.close_anexo_mensagem', function () {
    const idAnexo = $(this).attr('idanexo');
    if (!confirm("Deseja realmente excluir permanentemente este anexo?")) return;

    $.ajax({
        url: "metodo.php?metodo=deleteAnexoComentario",
        method: "POST",
        data: { id_anexo: idAnexo },
        success: function (res) {
            if (res.trim() === "ok") {
                $(`#anexo_msg_${idAnexo}`).fadeOut();
                M.toast({ html: "Anexo excluído!", classes: "rounded orange" });
            } else {
                M.toast({ html: res, classes: "rounded red" });
            }
        }
    });
});

$(document).on('click', '#updateComment', function () { 
    const formElement = document.getElementById('editMessageForm');
    const formData = new FormData(formElement);
    
    // Forçar os campos caso o FormData automático tenha falhado
    const idValue = $("#editMessageId").val();
    const textValue = $("#messageTextComment").val();
    
    formData.set('id_mensagem', idValue);
    formData.set('messageText', textValue);
    
    if (!idValue || !textValue) {
        return M.toast({ html: 'Erro: ID ou conteúdo do comentário ausente!', classes: 'rounded red' });
    }

    console.log("Enviando Comentário Editado (Final):", {
        method: "editaComentario",
        id: formData.get('id_mensagem'),
        texto: formData.get('messageText'),
        numFiles: formElement.querySelector('input[type=file]').files.length
    });
    
    $.ajax({
        url: 'metodo.php?metodo=editaComentario',
        method: "POST",
        data: formData,
        contentType: false,
        processData: false,
        dataType: 'json',
        success: function (responseData) {
            let isOk = false;
            if (typeof responseData === 'object' && responseData !== null) {
                isOk = responseData.success === true;
            } else if (typeof responseData === 'string') {
                isOk = responseData.trim() === "ok" || responseData.includes('"success":true');
            }

            if (isOk) {
                M.toast({ html: "Comentário atualizado!", classes: 'rounded green' });
                window.location.reload();
            } else {
                console.error("Erro do Servidor:", responseData);
                let err = (responseData && responseData.error) ? responseData.error : 'Erro ao salvar. Verifique o console.';
                M.toast({ html: err, classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.error("Erro AJAX:", textStatus, errorThrown);
            M.toast({ html: 'Erro na solicitação', classes: 'rounded red' });
        }
    });
});

$(document).on('click', '#diligenciar', function () { // Inserir diligencia no Recurso
    let metodo = "novaDiligencia";
    let idRec = $('#idRecurso').attr('idRec');
    
    // Usar FormData para suportar upload de arquivos
    const formElement = document.getElementById('postDiligenciaForm');
    const formData = new FormData(formElement);
    formData.append('id_recurso', idRec);

    // Realizar a solicitação POST
    let url = 'metodo.php?metodo=' + metodo;
    $.ajax({
        url: url,
        method: "POST",
        data: formData,
        contentType: false,
        processData: false,
        success: function (responseData) {
            if (responseData.trim() === "ok") {
                M.toast({ html: "Diligência salva com sucesso!", classes: 'rounded green' });
                setTimeout(() => window.location.reload(), 1000);
            } else {
                M.toast({ html: responseData, classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            M.toast({ html: 'Erro ao salvar diligência', classes: 'rounded red' });
        }
    });
});

$(document).on('click', '.editDiligence', function () {
    let id_dil = $(this).attr("comment");
    let comentario = $(this).closest(".diligence-card, li.collection-item").find(".mensagem-texto, p").html();
    comentario = comentario ? comentario.trim().replace(/<br\s*\/?>/gi, "\n") : "";
    $("#messageTextDiligencia").val(comentario);
    $("#editDiligenciaId").val(id_dil);

    let textarea = $("#messageTextDiligencia")[0];
    if (textarea) {
        textarea.style.height = "auto";
        textarea.style.height = textarea.scrollHeight + "px";
    }
    
    // Buscar anexos existentes
    $("#existingAttachmentsDiligence").html('<p class="center">Carregando anexos...</p>');
    $.ajax({
        url: "metodo.php?metodo=getDiligenciaAnexos",
        method: "POST",
        data: { id_diligencia: id_dil },
        success: function (response) {
            const anexos = JSON.parse(response);
            let html = "";
            if (anexos.length > 0) {
                anexos.forEach(ax => {
                    html += `
                    <div class="chip" id="anexo_dil_${ax.id}">
                        <i class="material-icons left tiny">attach_file</i>
                        ${ax.nome_arquivo}
                        <i class="close_anexo_diligencia material-icons right" style="cursor:pointer; font-size: 1.2rem; margin-left:8px" idanexo="${ax.id}">close</i>
                    </div>`;
                });
            } else {
                html = "<p class='grey-text' style='padding-left:10px; font-size:0.8rem'>Nenhum anexo prévio.</p>";
            }
            $("#existingAttachmentsDiligence").html(html);
        }
    });

    // Limpar o arquivo anterior do campo caso exista
    $("#editDiligenciaForm").find(".file-path").val("");
    $("#editDiligenciaForm").find("input[type=file]").val("");
});

$(document).on('click', '.close_anexo_diligencia', function () {
    const idAnexo = $(this).attr('idanexo');
    if (!confirm("Deseja realmente excluir permanentemente este anexo?")) return;

    $.ajax({
        url: "metodo.php?metodo=deleteAnexoDiligencia",
        method: "POST",
        data: { id_anexo: idAnexo },
        success: function (res) {
            if (res.trim() === "ok") {
                $(`#anexo_dil_${idAnexo}`).fadeOut();
                M.toast({ html: "Anexo excluído!", classes: "rounded orange" });
            } else {
                M.toast({ html: res, classes: "rounded red" });
            }
        }
    });
});

$(document).on('click', '#updateDiligence', function () {
    let metodo = "editaDiligencia";
    
    const formElement = document.getElementById('editDiligenciaForm');
    const formData = new FormData(formElement);

    const idValue = $("#editDiligenciaId").val();
    const textValue = $("#messageTextDiligencia").val();
    
    formData.set('id_diligencia', idValue);
    formData.set('messageText', textValue);

    if (!idValue || !textValue) {
        return M.toast({ html: 'Erro: ID ou conteúdo da diligência ausente!', classes: 'rounded red' });
    }

    $.ajax({
        url: "metodo.php?metodo=" + metodo,
        method: "POST",
        data: formData,
        contentType: false,
        processData: false,
        dataType: 'json',
        success: function (responseData) {
            let isOk = false;
            if (typeof responseData === 'object' && responseData !== null) {
                isOk = responseData.success === true;
            } else if (typeof responseData === 'string') {
                isOk = responseData.trim() === "ok" || responseData.includes('"success":true');
            }

            if (isOk) {
                M.toast({ html: "Diligência atualizada!", classes: 'rounded green' });
                window.location.reload();
            } else {
                console.error("Erro do Servidor:", responseData);
                let err = (responseData && responseData.error) ? responseData.error : 'Erro ao salvar diligência. Verifique o console.';
                M.toast({ html: err, classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.error("Erro AJAX:", textStatus, errorThrown);
            M.toast({ html: 'Erro na solicitação', classes: 'rounded red' });
        }
    });
});

// Suporte para Ctrl + V (Paste) de imagens nos campos de texto
$(document).on('paste', '#diligenciaText, #messageTextDiligencia, #messageText, #messageTextComment', function (e) {
    const items = (e.clipboardData || e.originalEvent.clipboardData).items;
    const textarea = $(this);
    const form = textarea.closest('form');
    const fileInput = form.find('input[type=file]')[0];

    for (const item of items) {
        if (item.type.indexOf("image") !== -1) {
            const blob = item.getAsFile();
            const timestamp = new Date().getTime();
            const fileName = `pasted_image_${timestamp}.png`;
            const file = new File([blob], fileName, { type: "image/png" });

            // Criar preview visual
            const reader = new FileReader();
            reader.onload = function(event) {
                const previewMap = {
                    'diligenciaText': '#pastePreviewDiligence',
                    'messageTextDiligencia': '#pastePreviewDiligenceEdit',
                    'messageText': '#pastePreviewComment',
                    'messageTextComment': '#pastePreviewCommentEdit'
                };
                const previewSelector = previewMap[textarea.attr('id')];
                if (previewSelector) {
                    $(previewSelector).append(`
                        <div class="col s3 m2" style="position:relative; margin-top:10px">
                            <img src="${event.target.result}" class="responsive-img z-depth-1 materialboxed">
                            <i class="material-icons tiny red-text" style="position:absolute; top:0; right:5px; cursor:pointer; background:white; border-radius:50%" onclick="$(this).parent().remove()">cancel</i>
                        </div>`);
                    initMaterialboxed();
                }
            };
            reader.readAsDataURL(blob);

            // Criar um DataTransfer para injetar o arquivo no input file real
            const dataTransfer = new DataTransfer();
            if (fileInput.files.length > 0) {
                for (let i = 0; i < fileInput.files.length; i++) {
                    dataTransfer.items.add(fileInput.files[i]);
                }
            }
            dataTransfer.items.add(file);
            fileInput.files = dataTransfer.files;

            $(fileInput).trigger('change');
            M.toast({ html: "Imagem colada!", classes: 'rounded blue' });
        }
    }
});

// Limpar previews ao fechar/abrir modais
$(document).on('click', '.modal-trigger', function() {
    $('#pastePreviewDiligence, #pastePreviewDiligenceEdit, #pastePreviewComment, #pastePreviewCommentEdit').empty();
});

$(document).on('click', '.notificarRequerente', function () {
    const id = $(this).attr('comment');
    
    M.toast({ html: 'Gerando prévia...', classes: 'rounded blue' });

    $.ajax({
        url: "metodo.php?metodo=previaEmailDiligencia",
        method: "POST",
        data: { id_diligencia: id },
        success: function (res) {
            const data = JSON.parse(res);
            if (data.success) {
                $("#previewEmailTo").text(data.to);
                $("#previewEmailCc").text(data.cc.join(", "));
                $("#previewEmailSubject").text(data.subject);
                $("#previewEmailBody").html(data.body);
                $("#btnConfirmSendDiligencia").attr("id_dil", id);
                
                const inst = M.Modal.getInstance(document.querySelector('#modalPreviewEmailDiligencia'));
                inst.open();
            } else {
                M.toast({ html: data.error || 'Erro ao gerar prévia', classes: 'rounded red' });
            }
        }
    });
});

$(document).on('click', '#btnConfirmSendDiligencia', function () {
    const id = $(this).attr('id_dil');
    const btn = $(this);
    
    btn.addClass('disabled').text('Enviando...');
    
    $.ajax({
        url: "metodo.php?metodo=notificarRequerente",
        method: "POST",
        data: { id_diligencia: id },
        success: function (responseData) {
            if (responseData.trim() === "ok") {
                M.toast({ html: "E-mail enviado com sucesso!", classes: 'rounded green' });
                setTimeout(() => window.location.reload(), 1500);
            } else {
                M.toast({ html: responseData, classes: 'rounded red' });
                btn.removeClass('disabled').text('Confirmar e Enviar');
            }
        },
        error: function () {
            M.toast({ html: 'Erro de conexão', classes: 'rounded red' });
            btn.removeClass('disabled').text('Confirmar e Enviar');
        }
    });
});

$(document).on('click', '#btnBuscaOcorrencia', function () {
    const termo = $('#buscaOcorrenciaInput').val();
    if (!termo) return M.toast({ html: "Digite um termo de busca", classes: 'rounded' });

    $.ajax({
        url: "metodo.php?metodo=buscarOcorrencia",
        method: "POST",
        data: { termo: termo },
        success: function (response) {
            const data = JSON.parse(response);
            let html = "";
            if (data.length > 0) {
                data.forEach(oc => {
                    html += `<a href="#!" class="collection-item vincularEstaOcorrencia" idOc="${oc.id}">
                                <b>ID ${oc.id}</b> - ${oc.bloco}/${oc.unidade} - ${oc.status}
                                <br><small>${oc.abertura}</small>
                             </a>`;
                });
            } else {
                html = "<p class='p-10 grey-text'>Nenhuma ocorrência encontrada.</p>";
            }
            $('#resultadoBuscaOcorrencia').html(html);
        }
    });
});

$(document).on('click', '.vincularEstaOcorrencia', function () {
    const idOc = $(this).attr('idOc');
    const idRec = $('#idRecurso').attr('idRec');

    $.ajax({
        url: "metodo.php?metodo=vincularOcorrencia",
        method: "POST",
        data: { id_recurso: idRec, id_ocorrencia: idOc },
        success: function (response) {
            if (response.trim() === "ok") {
                M.toast({ html: "Vínculo realizado!", classes: 'rounded green' });
                setTimeout(() => window.location.reload(), 1000);
            } else {
                M.toast({ html: response, classes: 'rounded red' });
            }
        }
    });
});

$(document).on('click', '.opVoto', function () { 
    let metodo = "votar";
    let idRec = $('#idRecurso').attr('idRec');
    let voto = $(this).attr('voto');
    const formData = {
        voto: voto,
        idRec: idRec
    };
    console.log(formData);

    // Realizar a solicitação GET para obter os dados desejados
    let url = 'metodo.php?metodo=' + metodo;
    $.ajax({
        url: url,
        method: "POST", // Defina o método como POST
        data: formData,
        dataType: 'json',
        success: function (responseData) {
            if (responseData.success) {
                M.toast({ html: 'Voto registrado!', classes: 'rounded green' });
                window.location.reload();
            } else {
                M.toast({ html: responseData.error || 'Erro ao registrar voto.', classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            console.log("Detalhes do erro: " + errorThrown);
        }
    });
});

$(document).on('click', '.recFase', function () { // Altera a fase do recurso
    let metodo = "mudaFase";
    let idRec = $('#idRecurso').attr('idRec');
    let fase = $(this).attr('fase');
    const formData = {
        fase: fase,
        idRec: idRec
    };
    console.log(formData);

    // Realizar a solicitação GET para obter os dados desejados
    let url = 'metodo.php?metodo=' + metodo;
    $.ajax({
        url: url,
        method: "POST", // Defina o método como POST
        data: formData,
        dataType: 'json',
        success: function (responseData) {
            if (responseData.success) {
                M.toast({ html: 'Fase alterada!', classes: 'rounded green' });
                window.location.reload();
            } else {
                M.toast({ html: responseData.error || 'Erro ao alterar fase.', classes: 'rounded red' });
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.log("Erro na solicitação AJAX: " + textStatus);
            console.log("Detalhes do erro: " + errorThrown);
        }
    });
});

$(document).on('dblclick', '.recurso', function () { // Inserir novo Usuário
    let metodo = "recurso";
    let recurso = $(this).attr("rec");

    // Realizar a solicitação GET para obter os dados desejados
    let url = 'index.php?pag=' + metodo + '&rec=' + recurso;
    console.log(url);

    window.location.href = url;

});

$(document).on('click', '.recurso', function () { // Inserir novo Usuário
    M.toast({ html: "Clique duplo para entrar ", classes: 'rounded' });

});

$(document).on('submit', '#changePasswordForm', function (event) {
    event.preventDefault();

    var currentPassword = $('#currentPassword').val();
    var newPassword = $('#newPassword').val();
    var confirmPassword = $('#confirmPassword').val();

    if (newPassword != confirmPassword) {
        M.toast({ html: "Nova senha e confirmação não são iguais ", classes: 'rounded' });
        return;
    }

    // Exemplo de chamada AJAX para enviar os dados ao servidor
    $.post('metodo.php?metodo=trocaSenha', {
        currentPassword: currentPassword,
        newPassword: newPassword
    }, function (response) {
        if (response.success) {
            M.toast({ html: 'Senha alterada com sucesso!', classes: 'rounded green' });
        } else {
            M.toast({ html: response.error || 'Erro ao alterar senha.', classes: 'rounded red' });
        }
    }, 'json');
});

$(document).on('submit', '#updateThisUser', function (e) {
    e.preventDefault(); // Impede o envio padrão do formulário

    // Obtém os dados do formulário
    var formData = new FormData(this);

    // Obtém a base64 do avatar dos dados do formulário
    // var avatarBase64 = $(this).data('avatar');
    // if (avatarBase64) {
    // formData.append('avatarBase64', avatarBase64); // Adiciona a base64 aos dados do formulário
    // }

    $.ajax({
        type: 'POST',
        url: 'metodo.php?metodo=updateThisUser',
        data: formData,
        contentType: false,
        processData: false,
        dataType: 'json',
        success: function (response) {
            if (response.success) {
                M.toast({ html: 'Perfil atualizado!', classes: 'rounded green' });
                window.location.reload();
            } else {
                M.toast({ html: response.error || 'Erro ao atualizar perfil.', classes: 'rounded red' });
            }
        },
        error: function (xhr, status, error) {
            console.error(error);
        }
    });
});

$(document).on('keyup', '#unidade', function (event) {

    var unidadeValue = $(this).val().toUpperCase();
    var letra = unidadeValue.match(/[A-F]/);
    if (letra) {
        letra = letra[0]; // Pega a primeira letra encontrada
        console.log("Letra digitada: " + letra);
        $("#bloco").val(letra);
        M.FormSelect.init(document.querySelector("#bloco"));
    }
    unidadeValue = unidadeValue.replace(/[^0-9]/g, '');
    $(this).val(unidadeValue);
});

$(document).on('keyup', '#numero', function (event) {
    var entrada = $(this).val();
    var formData = new FormData();

    // Use uma expressão regular para extrair o número e o ano
    var matches = entrada.match(/^(\d{1,4})\/(\d{4})$/);

    if (matches) {
        var numero = matches[1];
        var ano = matches[2];

        // Adicione os valores extraídos ao objeto FormData
        formData.append('numero', numero);
        formData.append('ano', ano);

        console.log("Número: " + numero);
        console.log("Ano: " + ano);

        $.ajax({
            method: "POST",
            url: 'metodo.php?metodo=buscaHistorico',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json', // Defina o tipo de dados como JSON
            success: function (response) {
                if (response.data.notificacoes && response.data.notificacoes.length > 0) {
                    console.log("Encontrada Notificação");
                    ajustaValores(response.data.notificacoes[0]); // Passa a primeira notificação
                } else {
                    console.log("Nenhuma notificação encontrada");
                }

                // Verifica se há recursos e exibe alerta
                if (response.data.recursos && response.data.recursos.length > 0) {
                    // Filtra os recursos que têm número não nulo
                    const recursosValidos = response.data.recursos.filter(recurso =>
                        recurso.numero !== null && recurso.numero !== undefined && recurso.numero !== ''
                    );

                    if (recursosValidos.length > 0) {
                        var qtdRecursos = recursosValidos.length;
                        var numero = $('#numero').val();
                        alert("Atenção! Recurso já cadastrado.");
                        console.log("Recursos válidos encontrados:", recursosValidos);
                        window.location.href = 'index.php?pag=recurso&rec=' + encodeURIComponent(numero);
                    }
                }
            },
            error: function (xhr, status, error) {
                // Lida com erros
                console.error(error);
            }
        });
    }
});

$(document).on('paste', '.fato', function (e) {
    var self = this;
    setTimeout(function () {
        var entrada = $(self).val();
        // Remover apenas quebras de linha excessivas ao colar
        entrada = entrada.replace(/[\r\n]+/g, ' ').replace(/\s+/g, ' ');
        $(self).val(entrada);
    }, 100);
});


$(document).on('submit', '#atualizarRecursoForm', function (e) {
    e.preventDefault(); // Impede o envio padrão do formulário

    // Obtém os dados do formulário

    var formData = new FormData(this);
    var numeroValue = formData.get('numero');
    $.ajax({
        type: 'POST',
        url: 'metodo.php?metodo=atualizarRecurso',
        data: formData,
        contentType: false,
        processData: false,
        dataType: 'json',
        success: function (response) {
            if (response.success) {
                M.toast({ html: 'Recurso atualizado!', classes: 'rounded green' });
                window.location.href = "index.php?pag=recurso&rec=" + numeroValue;
            } else {
                M.toast({ html: response.error || 'Erro ao atualizar recurso.', classes: 'rounded red' });
            }
        },
        error: function (xhr, status, error) {
            console.error(error);
        }
    });
});

$(document).on('dblclick', '.edit-retirado', function (e) {
    var id = $(this).data('id');
    var originalValue = $(this).text();
    var formattedDate = originalValue.split('/').reverse().join('-');

    // Substituir a célula pelo input
    $(this).html('<input type="date" class="edit-retirado-input" value="' + formattedDate + '">');
    $('.edit-retirado-input').focus();

    // Adicionar evento para tratar Enter e perda de foco
    $('.edit-retirado-input').on('blur keypress', function (e) {
        if (e.type === 'blur' || (e.type === 'keypress' && e.which === 13)) {
            var newValue = $(this).val();

            // Enviar dados para o servidor usando AJAX
            $.ajax({
                url: 'metodo.php?metodo=atualizaDataRetiradaNotificacao',
                method: 'POST',
                data: { virtual: id, dia_retirada: newValue },
                success: function (response) {
                    M.toast({ html: response, classes: 'rounded' });
                    // Atualizar a célula com o novo valor se a atualização for bem-sucedida
                    if (response === 'success') {
                        $('.edit-retirado[data-id="' + id + '"]').text(newValue);
                    } else {
                        // Lidar com erros, se necessário
                        console.log('Erro ao atualizar');
                    }
                },
                error: function () {
                    console.log('Erro de requisição AJAX');
                }
            });
        }
    });
});

// Abertura do modal de multa através do botão do Card (Touch-friendly)
$(document).on('click', '.btn-abrir-modal-cobranca', function (e) {
    e.preventDefault();
    var $btn = $(this);
    var id = $btn.data('id') || '';
    var numero = $btn.data('numero') || '';
    var ano = $btn.data('ano') || '';
    var unidade = $btn.data('unidade') || '';
    var bloco = $btn.data('bloco') || '';
    var valor = $btn.data('valor') || '';
    var dataVencimento = $btn.data('vencimento') || '';
    var dataPagamento = $btn.data('pagamento') || '';

    // Se id não foi montado, monta a partir de numero e ano
    if (!id && numero && ano) {
        id = numero + '/' + ano;
    } else if (id && (!numero || !ano)) {
        var partes = id.split('/');
        numero = partes[0];
        ano = partes[1] || '';
    }

    // Preencher o modal com os dados
    $('#modal-multa-numero').text(numero + '/' + ano);
    $('#modal-multa-unidade').text(unidade);
    $('#modal-multa-bloco').text(bloco);
    $('#modal-multa-id').val(id);
    $('#modal-multa-numero-raw').val(numero);
    $('#modal-multa-ano-raw').val(ano);

    // Formatar valor se houver
    if (valor !== '' && valor !== '-') {
        var valorLimpo = String(valor).replace('R$ ', '').replace(/\./g, '').replace(',', '.');
        $('#valor-multa').val(valorLimpo);
    } else {
        $('#valor-multa').val('');
    }

    // Formatar data vencimento para input date (YYYY-MM-DD)
    if (dataVencimento && dataVencimento !== '-') {
        if (dataVencimento.indexOf('/') > -1) {
            $('#data-vencimento').val(dataVencimento.split('/').reverse().join('-'));
        } else {
            $('#data-vencimento').val(dataVencimento);
        }
    } else {
        $('#data-vencimento').val('');
    }

    // Formatar data pagamento para input date (YYYY-MM-DD)
    if (dataPagamento && dataPagamento !== '-') {
        if (dataPagamento.indexOf('/') > -1) {
            $('#data-pagamento').val(dataPagamento.split('/').reverse().join('-'));
        } else {
            $('#data-pagamento').val(dataPagamento);
        }
    } else {
        $('#data-pagamento').val('');
    }

    // Abrir o modal
    var modalElem = $('#modal-multa');
    var instance = M.Modal.getInstance(modalElem);
    if (instance) {
        instance.open();
    } else {
        modalElem.modal().modal('open');
    }
});

// Retrocompatibilidade: Duplo clique em células de tabela com classe .edit-multa-cobrada
$(document).on('dblclick', '.edit-multa-cobrada', function (e) {
    var row = $(this).closest('tr');
    var id = row.data('id');
    var numero = row.find('td:eq(0)').text();
    var ano = row.find('td:eq(1)').text();
    var unidade = row.find('td:eq(2)').text();
    var bloco = row.find('td:eq(3)').text();

    $('#modal-multa-numero').text(numero + '/' + ano);
    $('#modal-multa-unidade').text(unidade);
    $('#modal-multa-bloco').text(bloco);
    $('#modal-multa-id').val(id);

    var valorAtual = row.find('td:eq(11)').text();
    var dataVencAtual = row.find('td:eq(12)').text();
    var dataPagAtual = row.find('td:eq(13)').text();

    if (valorAtual !== '-' && valorAtual !== '') {
        $('#valor-multa').val(valorAtual.replace('R$ ', '').replace('.', '').replace(',', '.'));
    }

    if (dataVencAtual !== '-' && dataVencAtual !== '') {
        $('#data-vencimento').val(dataVencAtual.split('/').reverse().join('-'));
    }

    if (dataPagAtual !== '-' && dataPagAtual !== '') {
        $('#data-pagamento').val(dataPagAtual.split('/').reverse().join('-'));
    }

    $('#modal-multa').modal('open');
});

// Salvar dados da cobrança de multa via AJAX
$(document).on('click', '#salvar-multa', function (e) {
    e.preventDefault();
    var id = $('#modal-multa-id').val();
    var valor = $('#valor-multa').val();
    var dataVencimento = $('#data-vencimento').val();
    var dataPagamento = $('#data-pagamento').val();

    // Validação
    if (!valor || !dataVencimento) {
        M.toast({ html: 'Valor e Data de Vencimento são obrigatórios!', classes: 'red rounded' });
        return;
    }

    var $btnSalvar = $(this);
    $btnSalvar.prop('disabled', true).addClass('disabled');

    $.ajax({
        url: 'metodo.php?metodo=upsertMultaCobrada',
        method: 'POST',
        data: {
            id: id,
            valor: valor,
            data_vencimento: dataVencimento,
            data_pagamento: dataPagamento || ''
        },
        success: function (response) {
            $btnSalvar.prop('disabled', false).removeClass('disabled');
            if (response === 'success') {
                M.toast({ html: `Cobrança para a notificação <b>${id}</b> salva com sucesso!`, classes: 'green rounded' });
                $('#modal-multa').modal('close');

                // Atualizar visualmente se for tabela
                $(`tr[data-id="${id}"]`).remove();

                // Atualizar visualmente se for Card
                var $cardWrapper = $(`.card-cobranca-wrapper[data-id="${id}"]`);
                if ($cardWrapper.length > 0) {
                    var valorNum = parseFloat(valor);
                    var valorFmt = isNaN(valorNum) ? valor : 'R$ ' + valorNum.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    var dtVencFmt = dataVencimento.split('-').reverse().join('/');
                    var dtPagFmt = dataPagamento ? dataPagamento.split('-').reverse().join('/') : '-';

                    var $card = $cardWrapper.find('.card-cobranca');
                    $card.removeClass('card-status-pendente').addClass('card-status-cobrado');
                    
                    var $boxFin = $card.find('.box-financeiro-cobranca');
                    $boxFin.removeClass('box-fin-pendente').addClass('box-fin-pago');
                    $boxFin.find('.valor-multa-destaque').removeClass('grey-text text-darken-1').addClass('green-text text-darken-3').text(valorFmt);
                    $boxFin.find('.card-val-venc').text(dtVencFmt);
                    $boxFin.find('.card-val-pagto').text(dtPagFmt);

                    var $btnAcao = $card.find('.btn-abrir-modal-cobranca');
                    $btnAcao.removeClass('btn-cobranca-lancar').addClass('btn-cobranca-editar')
                        .attr('data-valor', valor)
                        .attr('data-vencimento', dtVencFmt)
                        .attr('data-pagamento', dtPagFmt)
                        .html('<i class="material-icons">edit</i> Editar');

                    // Se a página estiver filtrando apenas não cobradas (cobrada=Nao), remove o card
                    var urlParams = new URLSearchParams(window.location.search);
                    if (urlParams.get('cobrada') === 'Nao') {
                        $cardWrapper.fadeOut(400, function() {
                            $(this).remove();
                        });
                    }
                }
            } else {
                M.toast({ html: 'Erro ao salvar cobrança: ' + response, classes: 'red rounded' });
            }
        },
        error: function (xhr, status, error) {
            $btnSalvar.prop('disabled', false).removeClass('disabled');
            M.toast({ html: 'Erro de conexão: ' + error, classes: 'red rounded' });
        }
    });
});

// Abertura do modal para ajuste rápido de Data de Ciência no Card
$(document).on('click', '.edit-retirado-touch', function (e) {
    e.preventDefault();
    var id = $(this).data('id') || '';
    var diaAtual = $(this).data('dia') || '';

    $('#modal-ciencia-id').val(id);
    $('#modal-ciencia-subtitulo').html(`Notificação: <b>#${id}</b>`);

    if (diaAtual && diaAtual.indexOf('/') > -1) {
        $('#input-nova-data-ciencia').val(diaAtual.split('/').reverse().join('-'));
    } else {
        $('#input-nova-data-ciencia').val(diaAtual);
    }

    var modalElem = $('#modal-data-ciencia');
    var instance = M.Modal.getInstance(modalElem);
    if (instance) {
        instance.open();
    } else {
        modalElem.modal().modal('open');
    }
});

// Salvar nova data de ciência via AJAX
$(document).on('click', '#salvar-data-ciencia', function (e) {
    e.preventDefault();
    var id = $('#modal-ciencia-id').val();
    var novaData = $('#input-nova-data-ciencia').val();

    if (!novaData) {
        M.toast({ html: 'Por favor, selecione uma data.', classes: 'amber darken-2 rounded' });
        return;
    }

    $.ajax({
        url: 'metodo.php?metodo=atualizaDataRetiradaNotificacao',
        method: 'POST',
        data: { virtual: id, dia_retirada: novaData },
        success: function (response) {
            if (response === 'success' || response.indexOf('sucesso') > -1 || response === 'ok') {
                M.toast({ html: 'Data de ciência atualizada!', classes: 'green rounded' });
                $('#modal-data-ciencia').modal('close');

                var dataFmt = novaData.split('-').reverse().join('/');
                var $elem = $(`.edit-retirado-touch[data-id="${id}"]`);
                if ($elem.length > 0) {
                    $elem.attr('data-dia', dataFmt);
                    $elem.html(`<span class="badge-ciencia badge-prazo-ok">${dataFmt}</span>`);
                }
            } else {
                M.toast({ html: 'Resposta: ' + response, classes: 'rounded' });
            }
        },
        error: function () {
            M.toast({ html: 'Erro de comunicação ao salvar data.', classes: 'red rounded' });
        }
    });
});

// Busca rápida instantânea nos cards
$(document).on('input keyup', '#busca-rapida-cards', function () {
    var termo = $(this).val().toLowerCase().trim();
    var $limparBtn = $('#limpar-busca-rapida');

    if (termo.length > 0) {
        $limparBtn.removeClass('hide');
    } else {
        $limparBtn.addClass('hide');
    }

    $('.card-cobranca-wrapper').each(function () {
        var searchContent = $(this).attr('data-search') || '';
        if (termo === '' || searchContent.indexOf(termo) > -1) {
            $(this).show();
        } else {
            $(this).hide();
        }
    });

    if (window.recalcularResumoCobranca) {
        window.recalcularResumoCobranca();
    }
});

// Limpar busca rápida
$(document).on('click', '#limpar-busca-rapida', function () {
    $('#busca-rapida-cards').val('').trigger('input').focus();
});

// Toggle para recolher/expandir o formulário de filtros no mobile
$(document).on('click', '#btn-toggle-filtros', function () {
    var $painel = $('#painel-filtros-body');
    var $texto = $('#texto-toggle-filtros');
    if ($painel.is(':visible')) {
        $painel.slideUp(200);
        $texto.text('Mostrar Filtros');
    } else {
        $painel.slideDown(200);
        $texto.text('Ocultar Filtros');
    }
});

// Clique triplo para ocultar registros com o mesmo resultado / parecer
$(document).on('click', '.parecer, .click-triplo-target', function (e) {
    var $this = $(this);

    // Inicializar ou incrementar contador de cliques
    if (!$this.data('clickCount')) {
        $this.data('clickCount', 1);

        // Resetar após 1 segundo
        setTimeout(function () {
            $this.data('clickCount', 0);
        }, 1000);

    } else {
        $this.data('clickCount', $this.data('clickCount') + 1);
    }

    // Se for triplo clique
    if ($this.data('clickCount') === 3) {
        var valorParecer = ($this.attr('data-valor') || $this.text()).replace('⚖️', '').trim();

        if (valorParecer !== '') {
            var count = 0;

            // 1. Suporte a Cards (Visualização Atual)
            var $cardsMatch = $('.card-cobranca-wrapper').filter(function() {
                var cardParecer = ($(this).attr('data-parecer') || $(this).find('.chip-parecer, .parecer').text()).replace('⚖️', '').trim();
                return cardParecer.toLowerCase() === valorParecer.toLowerCase() && $(this).is(':visible');
            });

            if ($cardsMatch.length > 0) {
                count = $cardsMatch.length;
                $cardsMatch.fadeOut(300, function () {
                    $(this).remove();
                    if (window.recalcularResumoCobranca) {
                        window.recalcularResumoCobranca();
                    }
                });

                M.toast({
                    html: `✂️ Ocultados <b>${count}</b> cards com parecer: "<b>${valorParecer}</b>"`,
                    classes: 'orange darken-3 rounded',
                    displayLength: 4000
                });
            }

            // 2. Retrocompatibilidade: Linhas de Tabela
            var $rowsMatch = $('.parecer').filter(function() {
                return $(this).text().trim() === valorParecer && $(this).closest('tr').length > 0;
            });

            if ($rowsMatch.length > 0 && $cardsMatch.length === 0) {
                count = $rowsMatch.length;
                $rowsMatch.each(function () {
                    $(this).closest('tr').fadeOut(300, function () {
                        $(this).remove();
                    });
                });

                M.toast({
                    html: '✂️ Removidas ' + count + ' linhas com parecer: "' + valorParecer + '"',
                    classes: 'orange darken-3 rounded',
                    displayLength: 4000
                });

                var totalTabela = $("#listaSolucoes tr").length - 1 - count;
                $("#listaSolucoes_info").html("Total de itens: " + Math.max(0, totalTabela));
            }

        } else {
            M.toast({
                html: '⚠️ Parecer vazio para filtro!',
                classes: 'amber darken-3 rounded'
            });
        }

        // Resetar contador imediatamente
        $this.data('clickCount', 0);
    }
});

// --- Toolset Operacional por Unidade ---
window.globalToolsetResponse = null;

// Handlers dos botões de navegação temporal por Mês
$(document).on('click', '#btnMesAnterior', function () {
    let inputMes = $('#mesAnoFiltro');
    let curVal = inputMes.val();
    if (!curVal) curVal = new Date().toISOString().slice(0, 7);
    
    let parts = curVal.split('-');
    let d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 2, 1);
    let newMes = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    inputMes.val(newMes).trigger('change');
});

$(document).on('click', '#btnProximoMes', function () {
    let inputMes = $('#mesAnoFiltro');
    let curVal = inputMes.val();
    if (!curVal) curVal = new Date().toISOString().slice(0, 7);
    
    let parts = curVal.split('-');
    let d = new Date(parseInt(parts[0]), parseInt(parts[1]), 1);
    let newMes = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    inputMes.val(newMes).trigger('change');
});

$(document).on('click', '#btnMesAtual', function () {
    let inputMes = $('#mesAnoFiltro');
    let newMes = new Date().toISOString().slice(0, 7);
    inputMes.val(newMes).trigger('change');
});

// Auto-resolução de Bloco e Unidade ao digitar Vaga de Estacionamento
$(document).on('change blur', '#vagaFiltro', function () {
    let vaga = $(this).val();
    if (vaga && vaga.trim() !== '') {
        $.ajax({
            url: `metodo.php?metodo=buscarUnidadePorVaga&vaga=${encodeURIComponent(vaga)}`,
            method: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res && res.success) {
                    $('#unidade').val(res.unidade);
                    $('#bloco').val(res.bloco);
                    if (typeof M !== 'undefined' && M.FormSelect) {
                        M.FormSelect.init(document.querySelectorAll('select'));
                    }
                    if (typeof M !== 'undefined' && M.updateTextFields) {
                        M.updateTextFields();
                    }
                    M.toast({ html: `Vaga ${res.vaga} vinculada ao Bloco ${res.bloco} - Unidade ${res.unidade}`, classes: 'green rounded' });
                } else {
                    M.toast({ html: res.error || 'Vaga não encontrada.', classes: 'orange rounded' });
                }
            }
        });
    }
});

// Variáveis e Tokens de requisição assíncrona do Toolset
window._ajaxToolsetLocal = null;
window._ajaxToolsetVds = null;
window.globalToolsetLocalStats = null;

// Atualizador dos rótulos de mês nos aceleradores
window.atualizarLabelsMesHistorico = function (mesAno) {
    if (!mesAno) return;
    let anoStr = mesAno.substring(0, 4);
    let mesStr = mesAno.substring(5, 7);
    let mesExtenso = mesStr + '/' + anoStr;

    $('#labelMesEncomendas').text('(' + mesExtenso + ')');
    $('#labelMesAutorizacoes').text('(' + mesExtenso + ')');
    $('#labelMesAcessos').text('(' + mesExtenso + ')');
    $('#labelMesReservas').text('(' + mesExtenso + ')');
    $('#labelMesLiberacoesPortaria').text('(' + mesExtenso + ')');
    $('#labelAnoBoletos').text('(' + anoStr + ')');
};

// Skeletons e Spinners de Segundo Plano nas Seções da VDS
window.setVdsSectionsLoading = function () {
    const secoesVds = [
        { id: 'Moradores', nome: 'moradores' },
        { id: 'Encomendas', nome: 'encomendas' },
        { id: 'Autorizacoes', nome: 'autorizações de acesso' },
        { id: 'Acessos', nome: 'eventos de acesso' },
        { id: 'Reservas', nome: 'reservas de área comum' },
        { id: 'OcorrenciasAutoria', nome: 'ocorrências registradas' },
        { id: 'OcorrenciasTag', nome: 'ocorrências citadas' },
        { id: 'Boletos', nome: 'lançamentos e boletos' },
        { id: 'LiberacoesPortaria', nome: 'liberações de portaria' },
        { id: 'Visitantes', nome: 'visitantes cadastrados' }
    ];

    secoesVds.forEach(s => {
        $('#badgeCount' + s.id).html('<i class="material-icons tiny spinning" style="font-size:11px;">sync</i>');
        $('#conteudo' + s.id).html(`
            <div class="vds-loading-state center-align grey-text" style="padding:24px;">
                <div class="preloader-wrapper small active">
                    <div class="spinner-layer spinner-blue-only">
                        <div class="circle-clipper left"><div class="circle"></div></div>
                        <div class="gap-patch"><div class="circle"></div></div>
                        <div class="circle-clipper right"><div class="circle"></div></div>
                    </div>
                </div>
                <p style="margin-top:10px; font-size:0.85rem; font-weight:500; color:#546e7a;">
                    <i class="material-icons tiny spinning" style="vertical-align:middle;">sync</i> Carregando ${s.nome} na VDS em segundo plano...
                </p>
            </div>
        `);
    });
};

// Tratamento de falha de comunicação com a VDS (sem afetar dados locais)
window.handleVdsSyncError = function (unidade, bloco, mesAno) {
    let retryHtml = `
        <div class="center-align grey-text text-darken-1" style="padding:22px 16px;">
            <i class="material-icons orange-text text-darken-2" style="font-size:2.2rem;">cloud_off</i>
            <div style="font-weight:600; margin-top:6px; color:#455a64;">Não foi possível sincronizar com a VDS no momento</div>
            <div style="font-size:0.82rem; color:#78909c; margin-top:2px;">A API remota demorou para responder ou está instável. Os dados locais do nosso banco continuam acessíveis acima.</div>
            <button type="button" class="btn-flat btn-small waves-effect blue lighten-5 blue-text text-darken-3" 
                style="margin-top:10px; font-weight:600; border-radius:4px;"
                onclick="window.recarregarApenasVds('${unidade}', '${bloco}', '${mesAno}')">
                <i class="material-icons tiny left">refresh</i> Tentar carregar VDS novamente
            </button>
        </div>
    `;

    ['Moradores', 'Encomendas', 'Autorizacoes', 'Acessos', 'Reservas', 'OcorrenciasAutoria', 'OcorrenciasTag', 'Boletos', 'LiberacoesPortaria', 'Visitantes'].forEach(sec => {
        $('#conteudo' + sec).html(retryHtml);
        $('#badgeCount' + sec).text('!');
    });

    $('#conteudoVeiculos .vds-sync-placeholder').html(`
        <div class="orange-text center-align" style="padding:10px; font-size:0.85rem;">
            <i class="material-icons tiny" style="vertical-align:middle;">warning</i> Não foi possível carregar os veículos da VDS.
        </div>
    `);
    $('#badgeCountVeiculos').text('!');

    M.toast({ html: 'Dados locais carregados. VDS indisponível ou com alta latência.', classes: 'orange rounded' });
};

window.recarregarApenasVds = function (unidade, bloco, mesAno) {
    window.setVdsSectionsLoading();
    if (window.renderToolsetVeiculos && window.globalToolsetResponse) {
        window.renderToolsetVeiculos([], window.globalToolsetResponse.vagas || [], true);
    }
    window.carregarDadosVdsBackground(unidade, bloco, mesAno);
};

// FASE 2: Consulta em Segundo Plano à VDS
window.carregarDadosVdsBackground = function (unidade, bloco, mesAno) {
    if (window._ajaxToolsetVds) {
        window._ajaxToolsetVds.abort();
        window._ajaxToolsetVds = null;
    }

    window._ajaxToolsetVds = $.ajax({
        url: `metodo.php?metodo=toolsetUnidade&modo=vds&unidade=${encodeURIComponent(unidade)}&bloco=${encodeURIComponent(bloco)}&mesAno=${encodeURIComponent(mesAno)}`,
        method: 'GET',
        dataType: 'json',
        success: function (res) {
            window._ajaxToolsetVds = null;
            if (res && res.success) {
                window.globalToolsetResponse = Object.assign(window.globalToolsetResponse || {}, res);

                // Mesclar estatísticas locais com as remotas
                let fullStats = Object.assign({}, window.globalToolsetLocalStats || {}, res.estatisticas || {});
                window.renderToolsetDashboard(fullStats, false);

                // Renderizar todas as seções VDS
                window.renderToolsetMoradores(res.moradores || []);
                window.renderToolsetVeiculos(res.veiculos || [], window.globalToolsetResponse.vagas || [], false);
                window.renderToolsetVisitantes(res.visitantes || []);
                window.renderToolsetEncomendas(res.entregas || []);
                window.renderToolsetAutorizacoes(res.autorizacoes || []);
                window.renderToolsetAcessos(res.acessos || []);
                window.renderToolsetReservas(res.reservas || []);
                window.renderToolsetOcorrenciasAutoria(res.ocorrenciasAutoria || []);
                window.renderToolsetOcorrenciasTag(res.ocorrenciasTag || []);
                window.renderToolsetBoletos(res.boletos || []);
                window.renderToolsetLiberacoesPortaria(res.liberacoesPortaria || []);

                if (typeof $('.tooltipped').tooltip === 'function') {
                    $('.tooltipped').tooltip();
                }
            } else {
                window.handleVdsSyncError(unidade, bloco, mesAno);
            }
        },
        error: function (xhr, status) {
            if (status === 'abort') return;
            window._ajaxToolsetVds = null;
            window.handleVdsSyncError(unidade, bloco, mesAno);
        }
    });
};

function executarBuscaHistorico(unidade, bloco, mesAno) {
    // Abortar requisições ativas se houver
    if (window._ajaxToolsetLocal) {
        window._ajaxToolsetLocal.abort();
        window._ajaxToolsetLocal = null;
    }
    if (window._ajaxToolsetVds) {
        window._ajaxToolsetVds.abort();
        window._ajaxToolsetVds = null;
    }

    $('#emptyState').addClass('hide');
    $('#toolsetContainer').addClass('hide');
    $('#unitBrief').addClass('hide');
    $('#toolsetLoader').removeClass('hide');

    window.atualizarLabelsMesHistorico(mesAno);

    // FASE 1: Consultar banco local MySQL (resposta imediata em ~20ms)
    window._ajaxToolsetLocal = $.ajax({
        url: `metodo.php?metodo=toolsetUnidade&modo=local&unidade=${encodeURIComponent(unidade)}&bloco=${encodeURIComponent(bloco)}&mesAno=${encodeURIComponent(mesAno)}`,
        method: 'GET',
        dataType: 'json',
        success: function (res) {
            window._ajaxToolsetLocal = null;
            $('#toolsetLoader').addClass('hide');

            if (res && res.success) {
                window.globalToolsetLocalStats = res.estatisticas || {};
                window.globalToolsetResponse = res;

                // Renderizar imediatamente os dados locais no painel de KPIs
                window.renderToolsetDashboard(res.estatisticas, true);

                // Renderizar Notificações & Recursos (dados do MySQL local)
                window.renderToolsetNotificacoes(res.notificacoes || []);

                // Renderizar vagas locais de garagem com placeholder para veículos VDS
                window.renderToolsetVeiculos([], res.vagas || [], true);

                // Configurar skeletons e spinners de segundo plano nas seções VDS
                window.setVdsSectionsLoading();

                // Exibir container imediatamente para o usuário
                $('#toolsetContainer').removeClass('hide');
                $('#unitBrief').removeClass('hide');

                // Reinicializar collapsibles e tooltips
                $('.collapsible').collapsible({ accordion: false });
                $('.tooltipped').tooltip();

                // FASE 2: Disparar consultas remotas à API VDS em segundo plano
                window.carregarDadosVdsBackground(unidade, bloco, mesAno);
            } else {
                M.toast({ html: res.error || 'Erro ao consultar dados locais da unidade', classes: 'red rounded' });
                $('#emptyState').removeClass('hide');
            }
        },
        error: function (xhr, status) {
            if (status === 'abort') return;
            window._ajaxToolsetLocal = null;
            $('#toolsetLoader').addClass('hide');
            $('#emptyState').removeClass('hide');
            M.toast({ html: 'Erro de conexão ao consultar histórico local.', classes: 'red rounded' });
        }
    });
}

// Handler da Busca de Histórico / Toolset
$(document).on('click', '#buscaHistoricoUnidade', function (e) {
    let unidade = $("#unidade").val();
    let bloco = $("#bloco").val();
    let vaga = $("#vagaFiltro").val();
    let mesAno = $("#mesAnoFiltro").val() || new Date().toISOString().slice(0, 7);

    // Se unidade ou bloco estiverem vazios, mas vaga informada, resolver vaga primeiro
    if ((!unidade || !bloco) && vaga && vaga.trim() !== '') {
        $.ajax({
            url: `metodo.php?metodo=buscarUnidadePorVaga&vaga=${encodeURIComponent(vaga)}`,
            method: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res && res.success) {
                    $('#unidade').val(res.unidade);
                    $('#bloco').val(res.bloco);
                    if (typeof M !== 'undefined' && M.FormSelect) {
                        M.FormSelect.init(document.querySelectorAll('select'));
                    }
                    if (typeof M !== 'undefined' && M.updateTextFields) {
                        M.updateTextFields();
                    }
                    executarBuscaHistorico(res.unidade, res.bloco, mesAno);
                } else {
                    M.toast({ html: res.error || 'Vaga não encontrada.', classes: 'orange rounded' });
                }
            },
            error: function () {
                M.toast({ html: 'Erro ao consultar vaga de estacionamento.', classes: 'red rounded' });
            }
        });
        return;
    }

    if (!unidade || !bloco) {
        M.toast({ html: 'Informe a Unidade e o Bloco (ou a Vaga)!', classes: 'orange rounded' });
        return;
    }

    executarBuscaHistorico(unidade, bloco, mesAno);
});

$(document).on('change', '#mesAnoFiltro', function () {
    let unidade = $('#unidade').val();
    let bloco = $('#bloco').val();
    if (unidade && bloco) {
        let mesAno = $(this).val() || new Date().toISOString().slice(0, 7);
        // Se a unidade já estiver exibida com notificações carregadas, só atualiza os dados do mês da VDS
        if (!$('#toolsetContainer').hasClass('hide') && window.globalToolsetResponse && window.globalToolsetResponse.notificacoes) {
            window.atualizarLabelsMesHistorico(mesAno);
            window.setVdsSectionsLoading();
            window.carregarDadosVdsBackground(unidade, bloco, mesAno);
        } else {
            $('#buscaHistoricoUnidade').click();
        }
    }
});

// Renderização da Dashboard KPI da Unidade (Suporta estado parcial assíncrono)
window.renderToolsetDashboard = function (stats, isVdsLoading) {
    if (!stats) return;

    let seloInadimplencia = '';
    if (!isVdsLoading && stats.inadimplente) {
        seloInadimplencia = `
            <div class="col s12" style="margin-bottom:12px;">
                <div class="card-panel red darken-2 white-text flex-responsive" style="padding:12px 18px; border-radius:8px; display:flex; align-items:center; gap:12px; box-shadow: 0 4px 12px rgba(211,47,47,0.35);">
                    <i class="material-icons" style="font-size:2.2rem;">warning</i>
                    <div>
                        <div style="font-weight:bold; font-size:1.1rem; text-transform:uppercase; letter-spacing:0.5px;">⚠️ UNIDADE INADIMPLENTE</div>
                        <div style="font-size:0.85rem; opacity:0.95;">Esta unidade possui débitos ou pendências financeiras registradas na administração do condomínio.</div>
                    </div>
                </div>
            </div>
        `;
    }

    let veiculosVal = isVdsLoading ? '<i class="material-icons tiny spinning" style="font-size:1.4rem;">sync</i>' : (stats.totalVeiculos || 0);
    let visitantesVal = isVdsLoading ? '<i class="material-icons tiny spinning" style="font-size:1.4rem;">sync</i>' : (stats.totalVisitantes || 0);
    let entregasVal = isVdsLoading ? '<i class="material-icons tiny spinning" style="font-size:1.4rem;">sync</i>' : (stats.totalEntregas || 0);
    let entregasLbl = isVdsLoading ? 'Encomendas (VDS...)' : `Encomendas (${stats.entregasPendentes || 0} Pend)`;
    let autorizacoesVal = isVdsLoading ? '<i class="material-icons tiny spinning" style="font-size:1.4rem;">sync</i>' : (stats.totalAutorizacoes || 0);
    let acessosVal = isVdsLoading ? '<i class="material-icons tiny spinning" style="font-size:1.4rem;">sync</i>' : (stats.totalAcessos || 0);

    let ocorrenciasHtml = isVdsLoading 
        ? `<div style="font-weight:500; font-size:0.92rem; opacity:0.9;"><i class="material-icons tiny spinning" style="font-size:1.1rem; vertical-align:middle; margin-right:4px;">sync</i> Sincronizando ocorrências com VDS...</div>`
        : `<div style="font-weight:600; font-size:1.05rem;">Própria Autoria: ${stats.totalChamadosAutoria || 0} | Citada/Tag: ${stats.totalChamadosTag || 0}</div>`;

    let boletosHtml = isVdsLoading
        ? `<div style="font-weight:500; font-size:0.92rem; opacity:0.9;"><i class="material-icons tiny spinning" style="font-size:1.1rem; vertical-align:middle; margin-right:4px;">sync</i> Sincronizando financeiro com VDS...</div>`
        : `<div style="font-weight:600; font-size:1.05rem;">Total no Ano: ${stats.totalBoletos || 0} | Em Aberto: ${stats.boletosAbertos || 0}</div>`;

    let kpiHtml = seloInadimplencia + `
        <div class="col s12 m4 l3" style="margin-bottom:10px;">
            <div class="kpi-card-toolset red darken-1" onclick="window.focusToolsetSection(2);">
                <div class="kpi-val">${stats.totalNotificacoes || 0}</div>
                <div class="kpi-lbl">Notificações (${stats.totalMultas || 0} Multas / ${stats.totalAdvertencias || 0} Adv)</div>
            </div>
        </div>
        <div class="col s12 m4 l3" style="margin-bottom:10px;">
            <div class="kpi-card-toolset blue darken-2" onclick="window.focusToolsetSection(2);">
                <div class="kpi-val">${stats.totalRecursos || 0}</div>
                <div class="kpi-lbl">Recursos (${stats.recursosMantidos || 0} M / ${stats.recursosRevogados || 0} R / ${stats.recursosConvertidos || 0} C)</div>
            </div>
        </div>
        <div class="col s12 m4 l2" style="margin-bottom:10px;">
            <div class="kpi-card-toolset blue-grey darken-3" onclick="window.focusToolsetSection(1);">
                <div class="kpi-val">${veiculosVal}</div>
                <div class="kpi-lbl">Veículos Cadastrados</div>
            </div>
        </div>
        <div class="col s12 m4 l2" style="margin-bottom:10px;">
            <div class="kpi-card-toolset purple darken-2" onclick="window.focusToolsetSection(11);">
                <div class="kpi-val">${visitantesVal}</div>
                <div class="kpi-lbl">Visitantes / Prestadores</div>
            </div>
        </div>
        <div class="col s12 m4 l2" style="margin-bottom:10px;">
            <div class="kpi-card-toolset amber darken-3" onclick="window.focusToolsetSection(3);">
                <div class="kpi-val">${entregasVal}</div>
                <div class="kpi-lbl">${entregasLbl}</div>
            </div>
        </div>
        <div class="col s12 m4 l3" style="margin-bottom:10px;">
            <div class="kpi-card-toolset teal darken-1" onclick="window.focusToolsetSection(4);">
                <div class="kpi-val">${autorizacoesVal}</div>
                <div class="kpi-lbl">Acessos Autorizados</div>
            </div>
        </div>
        <div class="col s12 m4 l3" style="margin-bottom:10px;">
            <div class="kpi-card-toolset deep-purple darken-1" onclick="window.focusToolsetSection(5);">
                <div class="kpi-val">${acessosVal}</div>
                <div class="kpi-lbl">Eventos de Acesso (Mês)</div>
            </div>
        </div>
        <div class="col s12 m6 l6" style="margin-top:5px; margin-bottom:5px;">
            <div class="kpi-card-toolset blue-grey darken-4" onclick="window.focusToolsetSection(7);" style="display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <div style="font-size:0.8rem; text-transform:uppercase; opacity:0.8;">Ocorrências no Condomínio</div>
                    ${ocorrenciasHtml}
                </div>
                <i class="material-icons">forum</i>
            </div>
        </div>
        <div class="col s12 m6 l6" style="margin-top:5px; margin-bottom:5px;">
            <div class="kpi-card-toolset green darken-2" onclick="window.focusToolsetSection(9);" style="display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <div style="font-size:0.8rem; text-transform:uppercase; opacity:0.8;">Situação Financeira / Boletos</div>
                    ${boletosHtml}
                </div>
                <i class="material-icons">monetization_on</i>
            </div>
        </div>
    `;

    $('#unitBrief').html(kpiHtml);
};


// 0. Renderizar Moradores da Unidade (Cards com foto, nome e tipo)
window.renderToolsetMoradores = function (list) {
    $('#badgeCountMoradores').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoMoradores').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">people_outline</i> Nenhum morador cadastrado para esta unidade.</div>');
        return;
    }

    let cardsHtml = '<div class="row" style="margin-bottom:0;">';
    list.forEach((m, idx) => {
        let avatarEl = m.foto ? 
            `<img src="${m.foto}" style="width:64px; height:64px; border-radius:50%; object-fit:cover; border:2px solid #00acc1; margin-bottom:6px;">` : 
            `<div style="width:64px; height:64px; border-radius:50%; background:#e0f7fa; display:flex; align-items:center; justify-content:center; margin:0 auto 6px auto; border:2px solid #00acc1;"><i class="material-icons cyan-text text-darken-2" style="font-size:2.5rem;">account_circle</i></div>`;

        let iconeDebugMorador = '';
        if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
            window.__debugCache = window.__debugCache || {};
            const dKey = 'm_' + Date.now() + '_' + idx;
            window.__debugCache[dKey] = m;
            if (m.uuid) {
                window.__debugCache['m_uuid_' + m.uuid] = m;
            }

            const onclDebug = m.uuid
                ? `onclick="(function(){var d=window.__debugCacheMoradoresDetalhados&&window.__debugCacheMoradoresDetalhados['${m.uuid}'];if(!d){d=window.__debugCache['m_uuid_${m.uuid}']||window.__debugCache['${dKey}'];} window.abrirModalDebugJson('Morador &mdash; ${(m.nome || 'N/A').replace(/'/g, '\\x27')}', d);})();"`
                : `onclick="window.abrirModalDebugJson('Morador &mdash; ${(m.nome || 'N/A').replace(/'/g, '\\x27')}', window.__debugCache['${dKey}']);"`;

            iconeDebugMorador = `
                <i class="material-icons tooltipped debug-terminal-icon"
                   style="position:absolute; top:8px; right:8px; font-size:1.15rem; cursor:pointer; color:#1565c0; opacity:0.95; z-index:4;"
                   ${onclDebug}
                   data-tooltip="Inspecionar JSON deste Morador" title="JSON Morador">terminal</i>
            `;
        }

        const hasUuid = !!(m && m.uuid);
        const nomeEscp = (m.nome || 'Morador').replace(/"/g, '&quot;');
        const fallbackJsonStr = hasUuid ? `{uuid:'${m.uuid}', nome:'${nomeEscp}', tipo:'${(m.tipo || 'Morador').replace(/'/g, "\\'")}'}` : 'null';
        const btnLupa = hasUuid
            ? `<button type="button" class="btn-lupa-preview"
                     onclick="event.stopPropagation(); event.preventDefault(); window.abrirDetalhesMorador('${m.uuid}', ${fallbackJsonStr});">
                   <i class="material-icons tiny">search</i> Ver detalhes
               </button>`
            : '';

        cardsHtml += `
            <div class="col s12 m6 l3">
                <div class="card-morador-wrapper">
                    <div class="morador-card-preview-lupa">${btnLupa}</div>
                    <div class="card-panel white center-align z-depth-1 hoverable" style="position:relative; border-radius:10px; padding:15px 10px; border:1px solid #e0e0e0; margin-bottom:12px;">
                        ${iconeDebugMorador}
                        ${avatarEl}
                        <div style="font-weight:bold; font-size:1rem; color:#37474f;" class="truncate" title="${m.nome}">${m.nome}</div>
                        <span class="badge-mini cyan darken-1 white-text" style="margin-top:6px; font-size:0.7rem; padding:2px 6px; border-radius:4px; display:inline-block;">${m.tipo || 'Morador'}</span>
                    </div>
                </div>
            </div>
        `;
    });
    cardsHtml += '</div>';

    $('#conteudoMoradores').html(cardsHtml);

    if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser() && typeof $.fn.tooltip === 'function') {
        setTimeout(function() { $('.tooltipped').tooltip(); }, 50);
    }
};

// 0.1 Renderizar Veículos da Unidade (Design Centralizado com Cores por Tipo + Vagas)
window.renderToolsetVeiculos = function (list, vagas, isVdsLoading) {
    list = list || [];
    vagas = vagas || (window.globalToolsetResponse ? window.globalToolsetResponse.vagas : []) || [];

    let vagasTexto = 'Nenhuma vaga vinculada';
    if (vagas && vagas.length > 0) {
        vagasTexto = vagas.map(vg => `Vaga ${vg.id_estacionamento || ''} (${vg.local || ''})`).join(' | ');
    }

    let vagasBannerHtml = `
        <div style="background:#f1f8e9; border:1px solid #c8e6c9; padding:10px 14px; border-radius:8px; margin-bottom:14px; display:flex; align-items:center; gap:8px; box-shadow:0 2px 4px rgba(0,0,0,0.02);">
            <i class="material-icons green-text text-darken-2" style="font-size:1.4rem;">local_parking</i>
            <div>
                <span style="font-weight:bold; color:#2e7d32; font-size:0.9rem;">Vaga(s) de Garagem da Unidade:</span>
                <span style="font-weight:600; color:#1b5e20; font-size:0.95rem; margin-left:4px;">${vagasTexto}</span>
            </div>
        </div>
    `;

    if (isVdsLoading) {
        $('#badgeCountVeiculos').html('<i class="material-icons tiny spinning" style="font-size:11px;">sync</i>');
        $('#conteudoVeiculos').html(vagasBannerHtml + `
            <div class="vds-sync-placeholder center-align grey-text" style="padding:24px;">
                <div class="preloader-wrapper small active">
                    <div class="spinner-layer spinner-blue-grey-only">
                        <div class="circle-clipper left"><div class="circle"></div></div>
                        <div class="gap-patch"><div class="circle"></div></div>
                        <div class="circle-clipper right"><div class="circle"></div></div>
                    </div>
                </div>
                <p style="margin-top:10px; font-size:0.85rem; font-weight:500; color:#455a64;">
                    <i class="material-icons tiny spinning" style="vertical-align:middle;">sync</i> Consultando veículos cadastrados na VDS...
                </p>
            </div>
        `);
        return;
    }

    $('#badgeCountVeiculos').text(list.length);

    if (list.length === 0) {
        $('#conteudoVeiculos').html(vagasBannerHtml + '<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">directions_car</i> Nenhum veículo cadastrado para esta unidade.</div>');
        return;
    }

    let cardsHtml = vagasBannerHtml + '<div class="row" style="margin-bottom:0;">';

    list.forEach((v, idx) => {
        let tipoLower = (v.tipo || '').toLowerCase();
        let isMoto = tipoLower.includes('moto');
        let isBici = tipoLower.includes('bici');
        let statusRaw = v.status;
        let isAtivo = (statusRaw === 1 || statusRaw === '1' || (typeof statusRaw === 'string' && statusRaw.trim() === '1'));

        let iconName = 'directions_car';
        let badgeColorClass = isAtivo ? 'blue-grey darken-3' : 'grey darken-2'; // Carro / Padrão

        if (!isAtivo) {
            badgeColorClass = 'grey darken-2';
        } else if (isMoto) {
            iconName = 'two_wheeler';
            badgeColorClass = 'deep-orange darken-2'; // Moto
        } else if (isBici) {
            iconName = 'pedal_bike';
            badgeColorClass = 'green darken-2'; // Bicicleta
        }

        let fotoHtml = v.foto ? 
            `<img src="${v.foto}" style="width:60px; height:60px; object-fit:cover; aspect-ratio:1/1; border-radius:8px; margin:0 auto 10px auto; display:block; border:1px solid #cfd8dc; ${!isAtivo ? 'filter:grayscale(60%);' : ''}">` : '';

        let descVeiculo = [v.marca, v.modelo, v.cor].filter(Boolean).join(' ') || 'Veículo';
        let propStr = v.proprietario ? `<div style="font-size:0.85rem; color:#455a64; font-weight:500; margin-top:4px;" class="truncate" title="${v.proprietario}"><i class="material-icons tiny" style="vertical-align:middle;">person</i> ${v.proprietario}</div>` : '';
        let obsStr = v.observacao ? `<div style="font-size:0.78rem; color:#757575; font-style:italic; margin-top:4px;" class="truncate" title="${v.observacao}"><i class="material-icons tiny" style="vertical-align:middle;">info</i> ${v.observacao}</div>` : '';

        let pcdBadge = v.portadorNecessidade ? 
            `<div style="margin-top:4px;"><span class="badge-mini blue darken-2 white-text font-weight-bold" style="font-size:0.72rem; padding:3px 8px; border-radius:4px; display:inline-flex; align-items:center; gap:3px;"><i class="material-icons tiny">accessible</i> Vaga PCD</span></div>` : '';

        let inativoBadge = !isAtivo ? 
            `<div style="margin-top:4px;"><span class="badge-mini grey darken-2 white-text font-weight-bold" style="font-size:0.72rem; padding:3px 8px; border-radius:4px; display:inline-flex; align-items:center; gap:3px;"><i class="material-icons tiny">block</i> INATIVO</span></div>` : '';

        let cardStyle = isAtivo ? 
            'position:relative; border-radius:12px; padding:16px 12px; border:1px solid #e0e0e0; margin-bottom:14px;' : 
            'position:relative; border-radius:12px; padding:16px 12px; border:1px dashed #b0bec5; margin-bottom:14px; opacity:0.65; background-color:#fafafa; filter:grayscale(30%);';

        let iconeDebugVeiculo = '';
        if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
            window.__debugCache = window.__debugCache || {};
            const dKey = 'v_' + Date.now() + '_' + idx;
            window.__debugCache[dKey] = v;
            iconeDebugVeiculo = `
                <i class="material-icons tooltipped debug-terminal-icon"
                   style="position:absolute; top:10px; right:10px; font-size:1.15rem; cursor:pointer; color:#1565c0; opacity:0.95; z-index:2;"
                   onclick="window.abrirModalDebugJson('Veículo &mdash; ${(v.placa || descVeiculo).replace(/'/g, '&#39;')}', window.__debugCache['${dKey}'])"
                   data-tooltip="Inspecionar JSON deste Veículo" title="JSON Veículo">terminal</i>
            `;
        }

        cardsHtml += `
            <div class="col s12 m6 l3">
                <div class="card-panel white center-align z-depth-1 hoverable" style="${cardStyle}">
                    ${iconeDebugVeiculo}
                    ${fotoHtml}
                    <div style="margin-bottom:8px;">
                        <span class="badge ${badgeColorClass} white-text font-weight-bold" style="float:none; padding:5px 14px; border-radius:6px; font-family:monospace; font-size:1.15rem; letter-spacing:1px; display:inline-flex; align-items:center; gap:6px; box-shadow:0 2px 6px rgba(0,0,0,0.15);">
                            <i class="material-icons tiny">${iconName}</i> ${v.placa}
                        </span>
                    </div>
                    <div style="font-weight:bold; font-size:1.05rem; color:${isAtivo ? '#1a237e' : '#546e7a'}; margin-bottom:2px;" class="truncate" title="${descVeiculo}">${descVeiculo}</div>
                    ${propStr}
                    ${pcdBadge}
                    ${inativoBadge}
                    ${obsStr}
                </div>
            </div>
        `;

    });
    cardsHtml += '</div>';

    $('#conteudoVeiculos').html(cardsHtml);

    if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser() && typeof $.fn.tooltip === 'function') {
        setTimeout(function() { $('.tooltipped').tooltip(); }, 50);
    }
};

// 0.2 Renderizar Visitantes e Prestadores da Portaria
window.renderToolsetVisitantes = function (list) {
    $('#badgeCountVisitantes').text(list ? list.length : 0);
    if (!list || list.length === 0) {
        $('#conteudoVisitantes').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">badge</i> Nenhum visitante ou prestador de serviço cadastrado na portaria para esta unidade.</div>');
        return;
    }

    let cardsHtml = '<div class="row" style="margin-bottom:0;">';
    list.forEach((v, idx) => {
        let avatarEl = v.foto ? 
            `<img src="${v.foto}" style="width:64px; height:64px; border-radius:50%; object-fit:cover; border:2px solid #8e24aa; margin-bottom:6px;">` : 
            `<div style="width:64px; height:64px; border-radius:50%; background:#f3e5f5; display:flex; align-items:center; justify-content:center; margin:0 auto 6px auto; border:2px solid #8e24aa;"><i class="material-icons purple-text text-darken-2" style="font-size:2.5rem;">person</i></div>`;

        let docStr = (v.documento && v.documento !== 'N/A') ? `<div style="font-size:0.78rem; color:#616161; margin-top:4px;" class="truncate" title="${v.documento}"><i class="material-icons tiny" style="vertical-align:middle;">assignment_ind</i> ${v.documento}</div>` : '';

        let iconeDebugVisitante = '';
        if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
            window.__debugCache = window.__debugCache || {};
            const dKey = 'vis_' + Date.now() + '_' + idx;
            window.__debugCache[dKey] = v;
            iconeDebugVisitante = `
                <i class="material-icons tooltipped debug-terminal-icon"
                   style="position:absolute; top:8px; right:8px; font-size:1.15rem; cursor:pointer; color:#1565c0; opacity:0.9;"
                   onclick="window.abrirModalDebugJson('Visitante/Prestador &mdash; ${(v.nome || 'N/A').replace(/'/g, '&#39;')}', window.__debugCache['${dKey}'])"
                   data-tooltip="Inspecionar JSON deste Visitante/Prestador" title="JSON Visitante">terminal</i>
            `;
        }

        cardsHtml += `
            <div class="col s12 m6 l3">
                <div class="card-panel white center-align z-depth-1 hoverable" style="position:relative; border-radius:12px; padding:15px 10px; border:1px solid #e0e0e0; margin-bottom:12px;">
                    ${iconeDebugVisitante}
                    ${avatarEl}
                    <div style="font-weight:bold; font-size:0.98rem; color:#4a148c;" class="truncate" title="${v.nome}">${v.nome}</div>
                    <span class="badge-mini purple darken-2 white-text" style="margin-top:6px; font-size:0.7rem; padding:2px 6px; border-radius:4px; display:inline-block;">${v.tipo || 'Visitante'}</span>
                    ${docStr}
                </div>
            </div>
        `;
    });
    cardsHtml += '</div>';

    $('#conteudoVisitantes').html(cardsHtml);

    if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser() && typeof $.fn.tooltip === 'function') {
        setTimeout(function() { $('.tooltipped').tooltip(); }, 50);
    }
};






window.focusToolsetSection = function (index) {
    let collapsible = M.Collapsible.getInstance($('#toolsetCollapsible'));
    if (collapsible) {
        collapsible.open(index);
        $('html, body').animate({
            scrollTop: $('#toolsetCollapsible').offset().top - 80
        }, 400);
    }
};

// 1. Renderizar Notificações (Histórico Completo)
window.renderToolsetNotificacoes = function (list) {
    $('#badgeCountNotificacoes').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoNotificacoes').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">info</i> Nenhuma notificação cadastrada para esta unidade.</div>');
        return;
    }

    let html = '';
    list.forEach(d => {
        let tipo = (d.notificacao || '').toUpperCase();
        let virtual = d.numero_ano_virtual || (d.numero + '/' + d.ano);
        
        let bgParecer = '';
        if (d.parecer) {
            let p = d.parecer.toUpperCase();
            if (p.includes('MANTER')) bgParecer = 'parecer-manter';
            else if (p.includes('CONVERTER')) bgParecer = 'parecer-converter';
            else if (p.includes('REVOGAR')) bgParecer = 'parecer-revogar';
        }

        let linkRecurso = d.recurso === 'Sim' ?
            `<a href="index.php?pag=recurso&rec=${encodeURIComponent(virtual)}" class="btn-small blue waves-effect waves-light tooltipped" data-tooltip="Visualizar Recurso"><i class="material-icons left" style="margin-right:4px;">visibility</i> Recurso</a>` :
            `<span class="grey-text text-lighten-1" style="font-size:0.85rem;"><i class="material-icons tiny">do_not_disturb</i> Sem recurso</span>`;

        let btnCiencia = `
            <button type="button" class="btn-small waves-effect waves-light grey lighten-3 grey-text text-darken-3 btn-abrir-modal-ciencia" data-virtual="${virtual}" data-retirada="${d.dia_retirada || ''}" style="margin-right:5px;" title="Registrar Ciência/Retirada">
                <i class="material-icons left tiny" style="margin-right:2px;">event_available</i> ${d.dia_retirada ? d.dia_retirada : 'Add Ciência'}
            </button>
        `;

        let btnCobranca = `
            <button type="button" class="btn-small waves-effect waves-light green lighten-4 green-text text-darken-4 btn-abrir-modal-cobranca" data-virtual="${virtual}" data-multa="${d.multa_cobrada || ''}" data-valor="${d.valor || ''}" data-vencimento="${d.data_vencimento || ''}" data-pagamento="${d.data_pagamento || ''}" title="Confirmar Cobrança de Multa">
                <i class="material-icons left tiny" style="margin-right:2px;">attach_money</i> ${d.multa_cobrada === 'Sim' ? ('Cobrado: R$ ' + d.valor) : 'Lançar Cobrança'}
            </button>
        `;

        html += `
            <div class="card hoverable card-notificacao-toolset ${tipo} ${bgParecer}" style="margin: 0.8rem 0;">
                <div class="card-content" style="padding: 12px 18px;">
                    <div class="row valign-wrapper flex-responsive" style="margin-bottom: 0;">
                        <div class="col s12 m2">
                            <span class="badge-mini ${tipo === 'MULTA' ? 'red' : 'orange'} white-text" style="display:inline-block; margin-bottom:4px;">${tipo || 'N/A'}</span>
                            <div style="font-weight: bold; font-size:1.05rem;">#${virtual}</div>
                            <small class="grey-text">${d.data_ocorrido ? ('Ocorrido: ' + d.data_ocorrido) : ''}</small>
                        </div>
                        <div class="col s12 m4">
                            <div style="font-weight: 600; font-size: 1.05rem;" class="indigo-text text-darken-3">${d.assunto || 'Sem Assunto'}</div>
                            ${d.detalhes ? `<div class="truncate grey-text text-darken-2" style="font-size:0.85rem;">${d.detalhes}</div>` : ''}
                            ${d.parecer ? `<div style="font-size:0.85rem; margin-top:4px;" class="teal-text text-darken-4"><b>Parecer:</b> ${d.parecer}</div>` : ''}
                        </div>
                        <div class="col s12 m6 right-align flex-responsive" style="gap:5px; justify-content:flex-end;">
                            ${btnCiencia}
                            ${btnCobranca}
                            ${linkRecurso}
                        </div>
                    </div>
                </div>
            </div>
        `;
    });

    $('#conteudoNotificacoes').html(html);
};

// 2. Renderizar Encomendas
window.renderToolsetEncomendas = function (list) {
    $('#badgeCountEncomendas').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoEncomendas').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">mark_email_read</i> Nenhuma encomenda registrada no mês selecionado.</div>');
        return;
    }

    let tableHtml = `
        <table class="striped responsive-table">
            <thead>
                <tr>
                    <th>Foto</th>
                    <th>Rastreio / ID</th>
                    <th>Descrição</th>
                    <th>Destinatário</th>
                    <th>Data / Hora Chegada</th>
                    <th>Status</th>
                    <th>Ação</th>
                </tr>
            </thead>
            <tbody>
    `;

    list.forEach((e, idx) => {
        let fotoImg = e.foto ? `<img src="${e.foto}" style="width:36px; height:36px; object-fit:cover; border-radius:4px; border:1px solid #ccc; cursor:pointer;" class="img-preview-entrega" data-uuid="${e.uuid}">` : `<i class="material-icons grey-text">inventory_2</i>`;
        let isEntregue = (e.retiradoMorador === true) || (e.status || '').toLowerCase().includes('entregue') || (e.status || '').toLowerCase().includes('retirado') || !!e.dtFim || !!e.retiradoPor;
        let stNome = e.status || e.statusDetalhado || (isEntregue ? 'Entregue' : 'Notificado');
        let statusBadge = isEntregue ? 
            `<span class="badge-mini green white-text font-weight-bold">${stNome}</span>` : 
            `<span class="badge-mini amber darken-2 white-text font-weight-bold">${stNome}</span>`;

        let colIdHtml = e.identificador ? 
            `<span class="badge blue lighten-4 blue-text text-darken-3 font-weight-bold" style="float:none; padding:3px 8px; border-radius:4px; display:inline-flex; align-items:center; gap:3px;"><i class="material-icons tiny">qr_code</i> ${e.identificador}</span>` : 
            `<span class="grey-text text-lighten-1" style="font-size:0.85rem;"><i class="material-icons tiny">hourglass_empty</i> Carregando...</span>`;

        let iconeDebugEntrega = '';
        if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
            window.__debugCache = window.__debugCache || {};
            const dKey = 'ent_' + Date.now() + '_' + idx;
            window.__debugCache[dKey] = e;
            if (e.uuid) {
                window.__debugCache['ent_uuid_' + e.uuid] = e;
            }
            const lblEnt = e.identificador || e.descricao || e.uuid || 'Encomenda';
            iconeDebugEntrega = `
                <i class="material-icons tooltipped debug-terminal-icon"
                   style="font-size:1.25rem; cursor:pointer; color:#1565c0; vertical-align:middle; margin-left:3px;"
                   onclick="window.abrirModalDebugJson('Encomenda &mdash; ${lblEnt.replace(/'/g, '&#39;')}', window.__debugCache['${e.uuid ? ('ent_uuid_' + e.uuid) : dKey}'] || window.__debugCache['${dKey}'])"
                   data-tooltip="Inspecionar JSON desta Encomenda" title="JSON Encomenda">terminal</i>
            `;
        }

        tableHtml += `
            <tr class="linha-entrega-toolset" data-uuid="${e.uuid}">
                <td class="center-align col-foto">${fotoImg}</td>
                <td class="col-identificador">${colIdHtml}</td>
                <td>${e.descricao || 'Pacote'}</td>
                <td>${e.destinatario || 'Morador'}</td>
                <td><i class="material-icons tiny grey-text">access_time</i> ${e.dthoraChegada || 'N/A'}</td>
                <td class="col-status">${statusBadge}</td>
                <td>
                    <button type="button" class="btn-small btn-flat waves-effect blue lighten-5 blue-text text-darken-3 btn-inspect-entrega" data-uuid="${e.uuid}">
                        <i class="material-icons tiny left">visibility</i> Ver
                    </button>
                    ${iconeDebugEntrega}
                </td>
            </tr>
        `;
    });

    tableHtml += `</tbody></table>`;
    $('#conteudoEncomendas').html(tableHtml);

    // Buscar em segundo plano identificador, foto e detalhes atualizados de cada entrega por UUID
    const rows = document.querySelectorAll('.linha-entrega-toolset[data-uuid]');
    rows.forEach(function (row) {
        const uuid = row.getAttribute('data-uuid');
        if (!uuid) return;

        fetch(`metodo.php?metodo=obterDetalhesEntrega&uuid=${encodeURIComponent(uuid)}`)
            .then(res => res.json())
            .then(resData => {
                if (resData && resData.success && resData.data) {
                    const d = resData.data;

                    if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
                        window.__debugCache = window.__debugCache || {};
                        window.__debugCache['ent_uuid_' + uuid] = d;
                    }

                    if (d.identificador) {
                        const colId = row.querySelector('.col-identificador');
                        if (colId) {
                            colId.innerHTML = `
                                <span class="badge blue lighten-4 blue-text text-darken-3 font-weight-bold" style="float:none; padding:3px 8px; border-radius:4px; display:inline-flex; align-items:center; gap:3px;">
                                    <i class="material-icons tiny">qr_code</i> ${d.identificador}
                                </span>
                            `;
                        }
                    } else {
                        const colId = row.querySelector('.col-identificador');
                        if (colId && colId.innerHTML.includes('Carregando...')) {
                            colId.innerHTML = '<span class="grey-text">N/A</span>';
                        }
                    }

                    // Atualizar Status com base no detalhe oficial retornado
                    const colStatus = row.querySelector('.col-status');
                    if (colStatus) {
                        let isEntregueD = (d.retiradoMorador === true) || (d.status || '').toLowerCase().includes('entregue') || (d.status || '').toLowerCase().includes('retirado') || !!d.dtFim || !!d.retiradoPor;
                        let stNomeD = d.status || d.statusDetalhado || (isEntregueD ? 'Entregue' : 'Notificado');
                        colStatus.innerHTML = isEntregueD ?
                            `<span class="badge-mini green white-text font-weight-bold">${stNomeD}</span>` :
                            `<span class="badge-mini amber darken-2 white-text font-weight-bold">${stNomeD}</span>`;
                    }

                    const fotoUrl = d.fotoUrlCompleta || (d.foto ? (d.foto.startsWith('http') ? d.foto : 'https://app.vidadesindico.com.br' . d.foto) : null);
                    if (fotoUrl) {
                        const colFoto = row.querySelector('.col-foto');
                        if (colFoto) {
                            colFoto.innerHTML = `<img src="${fotoUrl}" style="width:36px; height:36px; border-radius:4px; object-fit:cover; border:1px solid #90caf9; cursor:pointer;" class="img-preview-entrega" data-uuid="${uuid}">`;
                        }
                    }
                }
            })
            .catch(err => console.error('Erro ao carregar detalhes da entrega:', err));
    });

    if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser() && typeof $.fn.tooltip === 'function') {
        setTimeout(function() { $('.tooltipped').tooltip(); }, 80);
    }
};


// 3. Renderizar Autorizações de Acesso
window.renderToolsetAutorizacoes = function (list) {
    list = list || [];
    $('#badgeCountAutorizacoes').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoAutorizacoes').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">no_accounts</i> Nenhuma autorização de acesso registrada no mês selecionado.</div>');
        return;
    }

    let cardsHtml = '<div class="row" style="margin-bottom:0;">';
    list.forEach((a, idx) => {
        let fotoUrl = a.foto || 'https://via.placeholder.com/60?text=Pessoa';
        let autorizadoPorStr = window.vdsExtractStringValue ? window.vdsExtractStringValue(a.autorizadoPor, 'Morador') : (typeof a.autorizadoPor === 'object' ? (a.autorizadoPor.nome || 'Morador') : (a.autorizadoPor || 'Morador'));
        let statusStr = window.vdsExtractStringValue ? window.vdsExtractStringValue(a.status, 'Ativo') : (typeof a.status === 'object' ? (a.status.nome || 'Ativo') : (a.status || 'Ativo'));

        window.__aceleradorCache = window.__aceleradorCache || {};
        const cacheKey = `autorizacao_h_${idx}`;
        window.__aceleradorCache[cacheKey] = a;

        cardsHtml += `
            <div class="col s12 m6 l4">
                <div class="card-panel grey lighten-5 hoverable" style="border-radius:8px; padding:12px; border:1px solid #e0e0e0; margin-bottom:12px; cursor:pointer;" onclick="window.abrirModalDetalhesAutorizacao('${cacheKey}')">
                    <div style="display:flex; gap:12px; align-items:center;">
                        <img src="${fotoUrl}" style="width:50px; height:50px; border-radius:50%; object-fit:cover; border:2px solid #009688;">
                        <div style="flex:1; overflow:hidden;">
                            <div style="font-weight:bold; font-size:0.95rem;" class="truncate" title="${a.nome}">${a.nome}</div>
                            <small class="grey-text">${a.documento || 'Documento N/A'}</small>
                            <div style="font-size:0.8rem; margin-top:2px;" class="teal-text text-darken-3"><b>Vigência:</b> ${a.dtInicio} até ${a.dtFim}</div>
                        </div>
                    </div>
                    <div style="margin-top:8px; border-top:1px solid #eee; padding-top:6px; display:flex; justify-content:space-between; align-items:center; font-size:0.75rem;" class="grey-text">
                        <span>Por: <b>${autorizadoPorStr}</b></span>
                        <span class="badge-mini teal white-text" style="padding:2px 6px; border-radius:4px;">${statusStr}</span>
                    </div>
                    <div style="margin-top:8px; text-align:right;">
                        <button type="button" class="btn-small waves-effect waves-light green darken-1 white-text" onclick="event.stopPropagation(); window.abrirModalDetalhesAutorizacao('${cacheKey}')" style="height:24px; line-height:24px; padding:0 8px; font-size:0.75rem; border-radius:4px;">
                            Inspecionar <i class="material-icons right tiny" style="margin-left:2px;">search</i>
                        </button>
                    </div>
                </div>
            </div>
        `;
    });
    cardsHtml += '</div>';

    $('#conteudoAutorizacoes').html(cardsHtml);
};

window.abrirModalDetalhesAutorizacao = function (dataOrCacheKey) {
    var data = dataOrCacheKey;
    if (typeof data === 'string' && window.__aceleradorCache && window.__aceleradorCache[data]) {
        data = window.__aceleradorCache[data];
    }
    if (!data) return;

    var autorizadoPorStr = window.vdsExtractStringValue ? window.vdsExtractStringValue(data.autorizadoPor, 'Morador') : (typeof data.autorizadoPor === 'object' ? (data.autorizadoPor.nome || 'Morador') : (data.autorizadoPor || 'Morador'));
    var registradoPorStr = window.vdsExtractStringValue ? window.vdsExtractStringValue(data.registradoPor, 'Portaria') : (typeof data.registradoPor === 'object' ? (data.registradoPor.nome || 'Portaria') : (data.registradoPor || 'Portaria'));
    var statusStr = window.vdsExtractStringValue ? window.vdsExtractStringValue(data.status, 'Ativo') : (typeof data.status === 'object' ? (data.status.nome || 'Ativo') : (data.status || 'Ativo'));

    var html = '<h5 style="margin-top:0; color:#2e7d32; font-weight:600; display:flex; align-items:center; gap:6px;"><i class="material-icons">verified_user</i> Autorização de Acesso / Convite</h5>';
    if (data.foto) {
        html += '<div style="text-align:center; margin:15px 0;"><img src="' + data.foto + '" style="max-width:240px; max-height:200px; border-radius:12px; border:3px solid #2e7d32; box-shadow:0 4px 12px rgba(46,125,50,0.25);"></div>';
    }
    html += '<table class="striped" style="font-size:0.9rem; margin-top:10px;">';
    html += '<tr><td style="width:35%;"><b>Visitante / Prestador:</b></td><td><b style="font-size:1.05rem;">' + (data.nome || 'N/A') + '</b></td></tr>';
    if (data.documento) {
        html += '<tr><td><b>Documento:</b></td><td>' + data.documento + '</td></tr>';
    }
    html += '<tr><td><b>Validade da Liberação:</b></td><td>' + (data.dtInicio || 'N/A') + ' até ' + (data.dtFim || 'N/A') + '</td></tr>';
    html += '<tr><td><b>Autorizado Por (Morador):</b></td><td><span class="badge green lighten-4 green-text text-darken-4 font-weight-bold" style="float:none; padding:3px 8px; border-radius:4px;">' + autorizadoPorStr + '</span></td></tr>';
    html += '<tr><td><b>Cadastrado Por:</b></td><td>' + registradoPorStr + '</td></tr>';
    if (data.chave) {
        html += '<tr><td><b>Chave / Código QR:</b></td><td><code style="background:#e8f5e9; color:#1b5e20; padding:2px 8px; border-radius:4px; font-weight:bold;">' + data.chave + '</code></td></tr>';
    }
    html += '<tr><td><b>Status:</b></td><td><span class="badge blue lighten-4 blue-text text-darken-4" style="float:none; padding:2px 6px; border-radius:4px;">' + statusStr + '</span></td></tr>';
    html += '</table>';

    var modalEl = document.getElementById('modalInspecionarAcelerador');
    if (modalEl) {
        var contEl = document.getElementById('conteudoInspecionarAcelerador');
        if (contEl) contEl.innerHTML = html;
        if (typeof M !== 'undefined' && M.Modal) {
            var inst = M.Modal.getInstance(modalEl) || M.Modal.init(modalEl);
            inst.open();
        }
    } else if (typeof window.abrirModalDebugJson === 'function') {
        window.abrirModalDebugJson('Autorização de Acesso — ' + (data.nome || 'Visitante'), data);
    }
};

// 3.1 Renderizar Eventos de Acesso (Catracas, Portões, Biometria/Facial/Tags)
window.renderToolsetAcessos = function (list) {
    list = list || [];
    $('#badgeCountAcessos').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoAcessos').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">fingerprint</i> Nenhum evento de acesso registrado no mês selecionado.</div>');
        return;
    }

    let tableHtml = `
        <table class="striped highlight responsive-table" style="font-size:0.85rem;">
            <thead>
                <tr>
                    <th>Data / Hora</th>
                    <th>Pessoa / Morador / Visitante</th>
                    <th>Perfil</th>
                    <th>Evento / Ponto de Acesso</th>
                    <th>Sentido / Dispositivo</th>
                    <th>Ação</th>
                </tr>
            </thead>
            <tbody>
    `;

    list.forEach((acc, idx) => {
        let fotoImg = acc.fotoUrl ? 
            `<img src="${acc.fotoUrl}" style="width:32px; height:32px; border-radius:50%; object-fit:cover; border:1.5px solid #673ab7; vertical-align:middle; margin-right:6px;" alt="Foto">` : 
            `<div style="width:32px; height:32px; border-radius:50%; background:#ede7f6; display:inline-flex; align-items:center; justify-content:center; margin-right:6px; border:1.5px solid #d1c4e9; vertical-align:middle;"><i class="material-icons deep-purple-text tiny">person</i></div>`;

        let sentidoBadge = acc.saida ? 
            `<span class="badge blue lighten-5 blue-text text-darken-3 font-weight-bold" style="float:none; padding:2px 6px; border-radius:4px; font-size:0.75rem;">${acc.saida}</span>` : 
            '';

        let dispTexto = [acc.dispositivo, acc.receptor].filter(Boolean).join(' • ');

        let iconeDebugAcesso = '';
        if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
            window.__debugCache = window.__debugCache || {};
            const dKey = 'acc_' + Date.now() + '_' + idx;
            window.__debugCache[dKey] = acc;
            if (acc.uuid) {
                window.__debugCache['acc_uuid_' + acc.uuid] = acc;
            }
            const lblAcc = acc.pessoaNome || acc.tipoEvento || 'Acesso';
            iconeDebugAcesso = `
                <i class="material-icons tooltipped debug-terminal-icon"
                   style="font-size:1.2rem; cursor:pointer; color:#1565c0; vertical-align:middle; margin-left:4px;"
                   onclick="event.stopPropagation(); window.abrirModalDebugJson('Evento de Acesso &mdash; ${lblAcc.replace(/'/g, '&#39;')}', window.__debugCache['${acc.uuid ? ('acc_uuid_' + acc.uuid) : dKey}'] || window.__debugCache['${dKey}']);"
                   data-tooltip="Inspecionar JSON deste Acesso" title="JSON Acesso">terminal</i>
            `;
        }

        const cacheKey = `acesso_hist_${idx}`;
        window.__aceleradorCache = window.__aceleradorCache || {};
        window.__aceleradorCache[cacheKey] = acc;

        tableHtml += `
            <tr style="cursor:pointer;" onclick="window.abrirModalDetalhesAcesso('${cacheKey}')">
                <td><b>${acc.dthora || 'N/A'}</b></td>
                <td>
                    <div style="display:flex; align-items:center;">
                        ${fotoImg}
                        <div>
                            <b>${acc.pessoaNome || 'Morador / Visitante'}</b>
                        </div>
                    </div>
                </td>
                <td><span class="badge purple lighten-5 purple-text text-darken-4 font-weight-bold" style="float:none; padding:2px 6px; border-radius:4px; font-size:0.75rem;">${acc.perfil || 'Acesso'}</span></td>
                <td>
                    <b>${acc.tipoEvento || acc.statusAcesso || 'Acesso'}</b>
                    ${acc.modulo ? `<small class="grey-text display-block" style="font-size:0.75rem; display:block;">Ponto: ${acc.modulo}</small>` : ''}
                </td>
                <td>
                    ${sentidoBadge}
                    ${dispTexto ? `<small class="grey-text" style="font-size:0.75rem; margin-left:4px;">${dispTexto}</small>` : ''}
                </td>
                <td>
                    <button type="button" class="btn-small waves-effect waves-light deep-purple darken-1 white-text" onclick="event.stopPropagation(); window.abrirModalDetalhesAcesso('${cacheKey}');" style="height:24px; line-height:24px; padding:0 8px; font-size:0.75rem; border-radius:4px;">
                        Inspecionar <i class="material-icons right tiny" style="margin-left:2px;">search</i>
                    </button>
                    ${iconeDebugAcesso}
                </td>
            </tr>
        `;
    });

    tableHtml += `</tbody></table>`;
    $('#conteudoAcessos').html(tableHtml);

    if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser() && typeof $.fn.tooltip === 'function') {
        setTimeout(function() { $('.tooltipped').tooltip(); }, 80);
    }
};

window.abrirModalDetalhesAcesso = function(dataOrCacheKey) {
    let data = dataOrCacheKey;
    if (typeof dataOrCacheKey === 'string' && window.__aceleradorCache && window.__aceleradorCache[dataOrCacheKey]) {
        data = window.__aceleradorCache[dataOrCacheKey];
    }
    if (!data) return;

    let modalEl = document.getElementById('modalDetalhesAcesso');
    let targetConteudo = document.getElementById('conteudoDetalhesAcesso');
    if (!modalEl || !targetConteudo) return;

    let html = `
        <h5 style="margin-top:0; color:#4a148c; font-weight:600; display:flex; align-items:center; gap:8px;">
            <i class="material-icons">fingerprint</i> Inspecionar Evento de Acesso
        </h5>
    `;

    if (data.fotoUrl) {
        html += `
            <div style="text-align:center; margin:15px 0;">
                <img src="${data.fotoUrl}" style="max-width:240px; max-height:220px; border-radius:12px; border:3px solid #673ab7; box-shadow:0 4px 12px rgba(103,58,183,0.25);" alt="Foto do Acesso">
            </div>
        `;
    }

    html += `<table class="striped" style="font-size:0.9rem; margin-top:10px;">`;
    html += `<tr><td style="width:35%;"><b>Pessoa / Visitante:</b></td><td><b style="font-size:1.05rem; color:#263238;">${data.pessoaNome || 'N/A'}</b></td></tr>`;
    html += `<tr><td><b>Perfil / Categoria:</b></td><td><span class="badge purple lighten-4 purple-text text-darken-4 font-weight-bold" style="float:none; padding:3px 8px; border-radius:4px;">${data.perfil || 'N/A'}</span></td></tr>`;
    
    if (data.modulo) {
        html += `<tr><td><b>Ponto de Acesso (Módulo):</b></td><td><b>${data.modulo}</b></td></tr>`;
    }
    if (data.saida) {
        html += `<tr><td><b>Sentido:</b></td><td><span class="badge blue lighten-4 blue-text text-darken-3 font-weight-bold" style="float:none; padding:2px 6px; border-radius:4px;">${data.saida}</span></td></tr>`;
    }
    if (data.dispositivo || data.receptor) {
        html += `<tr><td><b>Dispositivo / Leitor:</b></td><td>${[data.dispositivo, data.receptor].filter(Boolean).join(' • ')}</td></tr>`;
    }
    html += `<tr><td><b>Data / Hora:</b></td><td><i class="material-icons tiny grey-text" style="vertical-align:middle;">event</i> ${data.dthora || 'N/A'}</td></tr>`;
    
    if (data.statusAcesso && data.statusAcesso !== data.tipoEvento) {
        html += `<tr><td><b>Status do Acesso:</b></td><td>${data.statusAcesso}</td></tr>`;
    }
    if (data.descricao) {
        html += `<tr><td><b>Observações:</b></td><td>${data.descricao}</td></tr>`;
    }
    html += `</table>`;

    targetConteudo.innerHTML = html;

    let debugFooter = document.getElementById('debugAcessoFooterModal');
    if (debugFooter) {
        if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
            debugFooter.innerHTML = `
                <button type="button" class="btn-flat btn-small waves-effect blue lighten-5 blue-text text-darken-3 font-weight-bold" onclick="window.abrirModalDebugJson('Evento de Acesso &mdash; ${(data.pessoaNome || 'Acesso').replace(/'/g, '\\x27')}', ${JSON.stringify(data).replace(/"/g, '&quot;')});">
                    <i class="material-icons left tiny">code</i> Ver JSON Bruto
                </button>
            `;
        } else {
            debugFooter.innerHTML = '';
        }
    }

    let instance = M.Modal.getInstance(modalEl) || M.Modal.init(modalEl);
    instance.open();
};

// 4. Renderizar Reservas de Área Comum
window.renderToolsetReservas = function (list) {
    $('#badgeCountReservas').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoReservas').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">event_busy</i> Nenhuma reserva de área comum encontrada para o mês selecionado.</div>');
        return;
    }

    let html = '<div class="row" style="margin-bottom:0;">';
    list.forEach(r => {
        html += `
            <div class="col s12 m6 l4">
                <div class="card-panel white" style="border-left: 4px solid #3f51b5; border-radius:6px; padding:12px; margin-bottom:10px; box-shadow:0 2px 6px rgba(0,0,0,0.06);">
                    <div style="font-weight:bold; font-size:1rem;" class="indigo-text text-darken-3">${r.recurso}</div>
                    <div style="font-size:0.85rem; margin-top:4px;" class="grey-text text-darken-2">
                        <i class="material-icons tiny">event</i> <b>Data:</b> ${r.dtReserva} ${r.horario ? ('(' + r.horario + ')') : ''}
                    </div>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:8px; border-top:1px dotted #ccc; padding-top:6px;">
                        <span class="badge-mini indigo lighten-4 indigo-text text-darken-4">${r.status}</span>
                        <span style="font-weight:bold; font-size:0.9rem;" class="green-text text-darken-2">${r.valor || 'Sem taxa'}</span>
                    </div>
                </div>
            </div>
        `;
    });
    html += '</div>';

    $('#conteudoReservas').html(html);
};

// 5. Renderizar Ocorrências de Autoria
window.renderToolsetOcorrenciasAutoria = function (list) {
    $('#badgeCountOcorrenciasAutoria').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoOcorrenciasAutoria').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">chat_bubble_outline</i> Nenhuma ocorrência registrada pela própria unidade.</div>');
        return;
    }

    let html = '';
    list.forEach(o => {
        let prot = o.protocolo || o.protocolo_vds || (o.numero && o.ano ? (o.numero + '/' + o.ano) : (o.id || o.numero || 'N/A'));
        if (!prot || prot === 'undefined/undefined' || prot === 'undefined') {
            prot = o.protocolo_vds || o.id || o.numero || 'N/A';
        }
        html += `
            <div class="card-panel white" style="border-left:4px solid #2196f3; padding:12px 18px; margin: 8px 0;">
                <div class="row valign-wrapper flex-responsive" style="margin-bottom:0;">
                    <div class="col s12 m2">
                        <span class="badge-mini blue white-text">Prot #${prot}</span>
                        <div style="font-size:0.75rem; margin-top:4px;" class="grey-text">${o.abertura || 'N/A'}</div>
                    </div>
                    <div class="col s12 m7">
                        <div style="font-weight:bold; font-size:1rem;" class="blue-text text-darken-4">${o.assunto || 'Ocorrência Morador'}</div>
                        <div style="font-size:0.85rem;" class="grey-text text-darken-2">${o.mensagem || o.descricao || ''}</div>
                    </div>
                    <div class="col s12 m3 right-align">
                        <a href="index.php?pag=livroDeOcorrencias&prot=${encodeURIComponent(prot)}" class="btn-small blue waves-effect waves-light">
                            <i class="material-icons left tiny">chat</i> Abrir Chat
                        </a>
                    </div>
                </div>
            </div>
        `;
    });

    $('#conteudoOcorrenciasAutoria').html(html);
};

// 6. Renderizar Ocorrências com Tag
window.renderToolsetOcorrenciasTag = function (list) {
    $('#badgeCountOcorrenciasTag').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoOcorrenciasTag').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">loyalty</i> Nenhuma ocorrência citando ou marcando a unidade.</div>');
        return;
    }

    let html = '';
    list.forEach(o => {
        let prot = o.protocolo || o.protocolo_vds || (o.numero && o.ano ? (o.numero + '/' + o.ano) : (o.id || o.numero || 'N/A'));
        if (!prot || prot === 'undefined/undefined' || prot === 'undefined') {
            prot = o.protocolo_vds || o.id || o.numero || 'N/A';
        }
        let tagTipo = (o.vinculo_final || 'citada').toUpperCase();
        html += `
            <div class="card-panel white" style="border-left:4px solid #9c27b0; padding:12px 18px; margin: 8px 0;">
                <div class="row valign-wrapper flex-responsive" style="margin-bottom:0;">
                    <div class="col s12 m2">
                        <span class="badge-mini purple white-text">Tag: ${tagTipo}</span>
                        <div style="font-size:0.75rem; margin-top:4px;" class="grey-text">Prot #${prot}</div>
                    </div>
                    <div class="col s12 m7">
                        <div style="font-weight:bold; font-size:1rem;" class="purple-text text-darken-4">${o.assunto || 'Ocorrência Citada'}</div>
                        <div style="font-size:0.85rem;" class="grey-text text-darken-2">Autor: Bl. ${o.bloco || ''} - Unid. ${o.unidade || ''} | ${o.abertura || ''}</div>
                    </div>
                    <div class="col s12 m3 right-align">
                        <a href="index.php?pag=livroDeOcorrencias&prot=${encodeURIComponent(prot)}" class="btn-small purple waves-effect waves-light">
                            <i class="material-icons left tiny">chat</i> Ver Conversa
                        </a>
                    </div>
                </div>
            </div>
        `;
    });

    $('#conteudoOcorrenciasTag').html(html);
};

// Helper para extrair valor texto de campos que podem vir como string ou objeto da API
window.vdsExtractStringValue = function (val, defaultVal) {
    if (!val) return defaultVal || 'N/A';
    if (typeof val === 'string' || typeof val === 'number') return String(val);
    if (typeof val === 'object') {
        return val.descricao || val.nome || val.situacao || val.status || val.tipo || val.detalhe || defaultVal || 'N/A';
    }
    return defaultVal || 'N/A';
};

// 7. Renderizar Lista de Boletos
window.renderToolsetBoletos = function (list) {
    $('#badgeCountBoletos').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoBoletos').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">account_balance_wallet</i> Nenhum boleto registrado na VDS para este ano.</div>');
        return;
    }

    let tableHtml = `
        <table class="striped responsive-table">
            <thead>
                <tr>
                    <th>Vencimento</th>
                    <th>Referência / Doc</th>
                    <th>Valor Total</th>
                    <th>Status</th>
                    <th>2ª Via / Multas</th>
                </tr>
            </thead>
            <tbody>
    `;

    list.forEach(b => {
        let statusStr = window.vdsExtractStringValue(b.status || b.situacao, 'Em Aberto');
        let isPago = statusStr.toLowerCase().includes('liquidado') || statusStr.toLowerCase().includes('pago');
        let statusBadge = isPago ? `<span class="badge-mini green white-text">${statusStr}</span>` : `<span class="badge-mini orange darken-2 white-text">${statusStr}</span>`;


        let valorFmt = b.valorTotal ? ('R$ ' + parseFloat(b.valorTotal).toFixed(2).replace('.', ',')) : (b.valor ? ('R$ ' + parseFloat(b.valor).toFixed(2).replace('.', ',')) : 'R$ 0,00');

        let btnSegundaVia = b.urlSegundaVia ? 
            `<a href="${b.urlSegundaVia}" target="_blank" class="btn-small green waves-effect waves-light" style="margin-right:4px;" title="Ver 2ª Via no Superlógica"><i class="material-icons tiny left">picture_as_pdf</i> 2ª Via</a>` : 
            '';

        let btnExtrairMultas = b.urlSegundaVia ?
            `<button type="button" class="btn-small btn-flat waves-effect blue lighten-5 blue-text text-darken-3 btn-extrair-multas-boleto" data-url="${encodeURIComponent(b.urlSegundaVia)}" data-status="${statusStr}" data-vencimento="${b.dtVencimento || ''}">
                <i class="material-icons tiny left">search</i> Extrair Multas
            </button>` : '';

        tableHtml += `
            <tr>
                <td><b>${b.dtVencimento ? window.formatDateBR(b.dtVencimento) : 'N/A'}</b></td>
                <td>${b.nossoNumero || b.referencia || 'Boleto Condominial'}</td>
                <td style="font-weight:bold;" class="green-text text-darken-3">${valorFmt}</td>
                <td>${statusBadge}</td>
                <td>
                    ${btnSegundaVia}
                    ${btnExtrairMultas}
                </td>
            </tr>
        `;
    });

    tableHtml += `</tbody></table>`;
    $('#conteudoBoletos').html(tableHtml);
};

// 8. Renderizar Liberações da Portaria (Caixa 9 VDS)
window.renderToolsetLiberacoesPortaria = function (list) {
    list = list || [];
    $('#badgeCountLiberacoesPortaria').text(list.length);
    if (!list || list.length === 0) {
        $('#conteudoLiberacoesPortaria').html('<div class="grey-text center-align" style="padding:20px;"><i class="material-icons tiny">meeting_room</i> Nenhuma liberação de portaria/controle de acesso registrada na VDS para este mês.</div>');
        return;
    }

    let tableHtml = `
        <table class="striped responsive-table" style="font-size:0.85rem;">
            <thead>
                <tr>
                    <th>Data / Hora</th>
                    <th>Tipo</th>
                    <th>Foto Visitante</th>
                    <th>Detalhes / Visitante</th>
                    <th>Liberado Por</th>
                    <th>Ação</th>
                </tr>
            </thead>
            <tbody>
    `;

    list.forEach(item => {
        let fotoHtml = item.fotoVisitanteUrl ? 
            `<img src="${item.fotoVisitanteUrl}" style="width:32px; height:32px; border-radius:50%; object-fit:cover; border:1px solid #00695c;" alt="Foto Visitante">` : 
            `<span class="grey-text spin-load-foto-visitante" style="font-size:0.8rem;"><i class="material-icons tiny spinning">sync</i></span>`;
        
        let porteiroFoto = item.fotoPorteiroUrl ? `<img src="${item.fotoPorteiroUrl}" style="width:24px; height:24px; border-radius:50%; object-fit:cover; border:1px solid #004d40; vertical-align:middle; margin-right:5px;" title="${item.cargo || 'Porteiro/Funcionário'}">` : '<i class="material-icons tiny grey-text" style="vertical-align:middle; margin-right:4px;">person</i>';
        let porHtml = `<span style="display:inline-flex; align-items:center;">${porteiroFoto} <span><b>${item.por || 'Portaria'}</b> ${item.cargo ? `<small class="grey-text">(${item.cargo})</small>` : ''}</span></span>`;

        tableHtml += `
            <tr style="cursor:pointer;" onclick="window.abrirModalDetalhesPortaria('${item.uuid || ''}')">
                <td>${item.dthora || item.dtExibicao}</td>
                <td><span class="badge teal lighten-4 teal-text text-darken-4 font-weight-bold" style="float:none; padding:3px 8px; border-radius:4px;">${item.tipoNome || item.titulo}</span></td>
                <td class="col-foto-visitante" data-uuid="${item.uuid || ''}">${fotoHtml}</td>
                <td><b>${item.mensagemClean || item.titulo}</b></td>
                <td>${porHtml}</td>
                <td>
                    <button class="btn-small waves-effect waves-light teal darken-2 white-text" type="button" onclick="event.stopPropagation(); window.abrirModalDetalhesPortaria('${item.uuid || ''}')" style="height:24px; line-height:24px; padding:0 8px; font-size:0.75rem; border-radius:4px;">
                        Inspecionar <i class="material-icons right tiny" style="margin-left:2px;">search</i>
                    </button>
                </td>
            </tr>
        `;
    });

    tableHtml += `</tbody></table>`;
    $('#conteudoLiberacoesPortaria').html(tableHtml);
    window.fetchFotosVisitantesEmSegundoPlano();
};

window.fetchFotosVisitantesEmSegundoPlano = function () {
    const cells = document.querySelectorAll('.col-foto-visitante[data-uuid]');
    cells.forEach(cell => {
        const uuid = cell.getAttribute('data-uuid');
        if (!uuid || cell.dataset.fotoCarregada === "true") return;

        fetch(`metodo.php?metodo=detalhesLiberacaoPortaria&uuid=${encodeURIComponent(uuid)}`)
            .then(res => res.json())
            .then(resData => {
                if (resData && resData.success && resData.data) {
                    const d = resData.data;
                    cell.dataset.fotoCarregada = "true";
                    if (d.fotoVisitanteUrl) {
                        cell.innerHTML = `<img src="${d.fotoVisitanteUrl}" style="width:32px; height:32px; border-radius:50%; object-fit:cover; border:1.5px solid #00695c; box-shadow:0 2px 4px rgba(0,0,0,0.15); cursor:pointer;" alt="Foto Visitante" title="Foto do Visitante Anexada">`;
                    } else {
                        cell.innerHTML = `<span class="grey-text" title="Sem foto de visitante anexada"><i class="material-icons tiny">person_outline</i></span>`;
                    }
                } else {
                    cell.innerHTML = `<span class="grey-text"><i class="material-icons tiny">person_outline</i></span>`;
                }
            })
            .catch(() => {
                cell.innerHTML = `<span class="grey-text"><i class="material-icons tiny">person_outline</i></span>`;
            });
    });
};


window.abrirModalDetalhesPortaria = function(uuid) {
    if (!uuid) {
        M.toast({ html: 'Identificador da ocorrência indisponível.', classes: 'orange rounded' });
        return;
    }

    var modalEl = document.getElementById('modalDetalhesLiberacaoPortaria') || document.getElementById('modalInspecionarAcelerador');
    if (!modalEl) return;

    var targetConteudo = document.getElementById('conteudoDetalhesPortaria') || document.getElementById('conteudoInspecionarAcelerador');
    
    if (targetConteudo) {
        targetConteudo.innerHTML = `
            <div class="center-align grey-text" style="padding:35px 20px;">
                <i class="material-icons spinning medium teal-text">sync</i>
                <p style="font-weight:500; margin-top:10px;">Carregando detalhes e eventos da liberação na VDS...</p>
            </div>
        `;
    }

    var instance = M.Modal.getInstance(modalEl) || M.Modal.init(modalEl);
    instance.open();

    var url = `metodo.php?metodo=detalhesLiberacaoPortaria&uuid=${encodeURIComponent(uuid)}`;

    $.ajax({
        url: url,
        type: 'GET',
        dataType: 'json',
        success: function(res) {
            if (res && res.success && res.data) {
                var d = res.data;
                var html = '';

                html += `<h5 style="margin-top:0; color:#00695c; font-weight:600; display:flex; align-items:center; gap:8px;">
                    <i class="material-icons">meeting_room</i> ${d.titulo || 'Liberação de Portaria (Caixa 9)'}
                </h5>`;

                if (d.fotoVisitanteUrl) {
                    html += `
                        <div style="text-align:center; margin:15px 0;">
                            <img src="${d.fotoVisitanteUrl}" style="max-width:240px; max-height:220px; border-radius:12px; border:3px solid #00695c; box-shadow:0 4px 12px rgba(0,105,92,0.25);" alt="Foto do Visitante">
                            <div class="grey-text text-darken-1" style="font-size:0.8rem; margin-top:4px; font-weight:500;">
                                <i class="material-icons tiny" style="vertical-align:middle;">badge</i> Foto do Visitante / Prestador Anexada
                            </div>
                        </div>
                    `;
                }

                html += `<table class="striped" style="font-size:0.9rem; margin-top:10px;">`;
                if (d.protocolo) {
                    html += `<tr><td style="width:35%;"><b>Protocolo VDS:</b></td><td><code style="background:#e0f2f1; color:#004d40; padding:2px 8px; border-radius:4px; font-weight:bold;">${d.protocolo}</code></td></tr>`;
                }
                html += `<tr><td><b>Tipo / Categoria:</b></td><td><span class="badge teal lighten-4 teal-text text-darken-4 font-weight-bold" style="float:none; padding:3px 8px; border-radius:4px;">${d.tipoNome || d.titulo}</span></td></tr>`;
                html += `<tr><td><b>Data / Hora:</b></td><td>${d.data || 'N/A'}</td></tr>`;

                if (d.por) {
                    var porteiroFoto = d.fotoPorteiroUrl ? `<img src="${d.fotoPorteiroUrl}" style="width:28px; height:28px; border-radius:50%; object-fit:cover; border:1.5px solid #004d40; vertical-align:middle; margin-right:6px;">` : '<i class="material-icons tiny grey-text" style="vertical-align:middle; margin-right:4px;">person</i>';
                    html += `<tr><td><b>Liberado Por (Atendente):</b></td><td><span style="display:inline-flex; align-items:center;">${porteiroFoto} <b>${d.por}</b></span></td></tr>`;
                }
                html += `</table>`;

                if (d.eventos && d.eventos.length > 0) {
                    html += `<h6 style="margin-top:20px; font-weight:bold; color:#37474f; border-bottom:2px solid #e0f2f1; padding-bottom:6px;">
                        <i class="material-icons tiny" style="vertical-align:middle;">history</i> Linha do Tempo dos Eventos (${d.eventos.length})
                    </h6>`;
                    html += `<div style="display:flex; flex-direction:column; gap:10px; margin-top:10px;">`;

                    d.eventos.forEach(function(ev) {
                        var isEntrada = (ev.tipo === 49);
                        var badgeColor = isEntrada ? 'teal' : 'grey';
                        var evIcon = isEntrada ? 'login' : 'logout';
                        var evTitulo = isEntrada ? 'Entrada / Liberação na Portaria' : (ev.mensagemClean || 'Registro de Saída');

                        var evPorteiroFoto = ev.fotoPorteiroUrl ? `<img src="${ev.fotoPorteiroUrl}" style="width:24px; height:24px; border-radius:50%; object-fit:cover; vertical-align:middle; margin-right:4px;">` : '';

                        html += `
                            <div style="background:${isEntrada ? '#f0fdf4' : '#f8fafc'}; border-left:4px solid ${isEntrada ? '#0d9488' : '#94a3b8'}; padding:10px 14px; border-radius:6px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                    <span class="badge ${badgeColor} lighten-4 ${badgeColor}-text text-darken-4 font-weight-bold" style="float:none; padding:2px 8px; border-radius:4px; display:inline-flex; align-items:center; gap:4px;">
                                        <i class="material-icons tiny">${evIcon}</i> ${ev.titulo || evTitulo}
                                    </span>
                                    <small class="grey-text font-weight-bold">${ev.dtHora || ''}</small>
                                </div>
                                ${ev.destino ? `<div style="font-size:0.85rem; color:#475569; margin:2px 0;"><b>Destino:</b> ${ev.destino}</div>` : ''}
                                ${ev.mensagemClean ? `<div style="font-size:0.88rem; color:#1e293b; white-space:pre-line; margin-top:4px;">${ev.mensagemClean}</div>` : ''}
                                ${ev.por ? `<div style="font-size:0.8rem; color:#64748b; margin-top:6px; display:flex; align-items:center;">${evPorteiroFoto} Registrado por <b>${ev.por}</b> ${ev.cargo ? '(' + ev.cargo + ')' : ''}</div>` : ''}
                            </div>
                        `;
                    });

                    html += `</div>`;
                }

                if (targetConteudo) {
                    targetConteudo.innerHTML = html;
                }
            } else {
                if (targetConteudo) {
                    targetConteudo.innerHTML = `<p class="red-text" style="padding:15px;">Erro ao carregar detalhes: ${(res && res.error) ? res.error : 'Falha de comunicação.'}</p>`;
                }
            }
        },
        error: function() {
            if (targetConteudo) {
                targetConteudo.innerHTML = '<p class="red-text" style="padding:15px;">Erro de conexão com o servidor.</p>';
            }
        }
    });
};



// Helper simples para formatar data BR YYYY-MM-DD -> DD/MM/YYYY
window.formatDateBR = function(dtStr) {
    if (!dtStr) return 'N/A';
    if (dtStr.includes('/')) return dtStr;
    let parts = dtStr.split('-');
    if (parts.length === 3) {
        return parts[2] + '/' + parts[1] + '/' + parts[0];
    }
    return dtStr;
};

// Handlers dos Modais de Ação Contextual nas Notificações
$(document).on('click', '.btn-abrir-modal-ciencia', function () {
    let virtual = $(this).data('virtual');
    let retirada = $(this).data('retirada');
    
    $('#virtualNotificacaoTarget').val(virtual);
    $('#lblNotificacaoVirtual').text('#' + virtual);
    
    if (retirada) {
        // Converter DD/MM/YYYY para YYYY-MM-DD se necessário
        let parts = retirada.split('/');
        if (parts.length === 3) {
            $('#inputDataRetirada').val(parts[2] + '-' + parts[1] + '-' + parts[0]);
        } else {
            $('#inputDataRetirada').val(retirada);
        }
    } else {
        $('#inputDataRetirada').val(new Date().toISOString().slice(0, 10));
    }

    M.Modal.getInstance($('#modalCienciaNotificacao')).open();
});

$(document).on('click', '#btnSalvarCiencia', function () {
    let virtual = $('#virtualNotificacaoTarget').val();
    let dataRetirada = $('#inputDataRetirada').val();

    if (!dataRetirada) {
        M.toast({ html: 'Informe a data de retirada!', classes: 'orange' });
        return;
    }

    $.post('metodo.php?metodo=atualizaDataRetiradaNotificacao', { virtual: virtual, dia_retirada: dataRetirada }, function (res) {
        if (res.trim() === 'success') {
            M.toast({ html: 'Data de ciência atualizada com sucesso!', classes: 'green rounded' });
            M.Modal.getInstance($('#modalCienciaNotificacao')).close();
            $('#buscaHistoricoUnidade').click();
        } else {
            M.toast({ html: 'Erro ao atualizar data de ciência', classes: 'red rounded' });
        }
    });
});

$(document).on('click', '.btn-abrir-modal-cobranca', function () {
    let virtual = $(this).data('virtual');
    let valor = $(this).data('valor');
    let vencimento = $(this).data('vencimento');
    let pagamento = $(this).data('pagamento');

    $('#cobrancaNotificacaoTarget').val(virtual);
    $('#lblCobrancaVirtual').text('#' + virtual);
    $('#inputValorMulta').val(valor || '');
    $('#inputVencimentoMulta').val(vencimento || '');
    $('#inputPagamentoMulta').val(pagamento || '');

    M.Modal.getInstance($('#modalCobrancaMulta')).open();
});

$(document).on('click', '#btnSalvarCobranca', function () {
    let virtual = $('#cobrancaNotificacaoTarget').val();
    let valor = $('#inputValorMulta').val();
    let vencimento = $('#inputVencimentoMulta').val();
    let pagamento = $('#inputPagamentoMulta').val();

    if (!valor || !vencimento) {
        M.toast({ html: 'Preencha valor e data de vencimento!', classes: 'orange' });
        return;
    }

    $.post('metodo.php?metodo=upsertMultaCobrada', {
        id: virtual,
        valor: valor,
        data_vencimento: vencimento,
        data_pagamento: pagamento
    }, function (res) {
        if (res.trim() === 'success') {
            M.toast({ html: 'Lançamento de cobrança registrado!', classes: 'green rounded' });
            M.Modal.getInstance($('#modalCobrancaMulta')).close();
            $('#buscaHistoricoUnidade').click();
        } else {
            M.toast({ html: res || 'Erro ao registrar cobrança', classes: 'red rounded' });
        }
    });
});

// Handler para inspeção de fotos de entrega
$(document).on('click', '.btn-inspect-entrega, .img-preview-entrega', function () {
    let uuid = $(this).data('uuid');
    if (!uuid) return;

    let modal = M.Modal.getInstance($('#modalDetalhesEntrega'));
    $('#conteudoModalEntrega').html('<div class="preloader-wrapper active"><div class="spinner-layer spinner-blue-only"><div class="circle-clipper left"><div class="circle"></div></div></div></div><p>Buscando detalhes...</p>');
    modal.open();

    $.get(`metodo.php?metodo=obterDetalhesEntrega&uuid=${encodeURIComponent(uuid)}`, function (res) {
        if (res && res.success && res.data) {
            let d = res.data;
            if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
                window.lastEntregaDebugData = d;
                window.__debugCache = window.__debugCache || {};
                window.__debugCache['ent_uuid_' + uuid] = d;
            }
            let foto = d.fotoUrlCompleta ? `<img src="${d.fotoUrlCompleta}" style="max-width:100%; max-height:350px; border-radius:8px; border:1px solid #ddd; margin-bottom:15px;">` : '<p class="grey-text" style="margin:10px 0;"><i class="material-icons tiny grey-text">image_not_supported</i> Sem foto registrada</p>';
            
            let isEntregue = (d.retiradoMorador === true) || (d.status || '').toLowerCase().includes('entregue') || (d.status || '').toLowerCase().includes('retirado') || !!d.dtFim || !!d.retiradoPor;
            let statusTexto = d.status || d.statusDetalhado || (isEntregue ? 'Entregue' : 'Notificado');
            let retNome = d.retiradoPor ? (typeof d.retiradoPor === 'object' ? (d.retiradoPor.nome || 'Morador') : d.retiradoPor) : null;

            let retiradaCard = '';
            if (isEntregue) {
                retiradaCard = `
                    <div style="margin-top:10px; padding:10px 14px; background:#e8f5e9; border:1px solid #a5d6a7; border-radius:6px;">
                        <p style="margin:0; color:#2e7d32; font-weight:700; font-size:0.9rem; display:flex; align-items:center; gap:4px;">
                            <i class="material-icons tiny">check_circle</i> Encomenda Retirada pelo Morador
                        </p>
                        ${d.dtFimFormatada || d.dtFim ? `<p style="margin:4px 0 0 0; font-size:0.85rem; color:#333;"><b>Data/Hora Retirada:</b> ${d.dtFimFormatada || d.dtFim}</p>` : ''}
                        ${retNome ? `<p style="margin:4px 0 0 0; font-size:0.85rem; color:#333;"><b>Retirado por:</b> <span class="badge green lighten-4 green-text text-darken-4 font-weight-bold" style="float:none; padding:2px 6px; border-radius:4px;">${retNome}</span></p>` : ''}
                    </div>
                `;
            } else {
                retiradaCard = `
                    <div style="margin-top:10px; padding:10px 14px; background:#fff8e1; border:1px solid #ffe082; border-radius:6px;">
                        <p style="margin:0; color:#e65100; font-weight:700; font-size:0.9rem; display:flex; align-items:center; gap:4px;">
                            <i class="material-icons tiny">schedule</i> Aguardando Retirada pelo Morador
                        </p>
                        <p style="margin:4px 0 0 0; font-size:0.85rem; color:#666;">A correspondência encontra-se na portaria/sala de correspondência e o morador já foi notificado via App VDS.</p>
                    </div>
                `;
            }

            let eventosHtml = '';
            if (d.eventos && Array.isArray(d.eventos) && d.eventos.length > 0) {
                eventosHtml = '<div style="margin-top:14px;"><b style="font-size:0.85rem; color:#444;">Histórico de Eventos na Portaria:</b><ul class="collection" style="margin:6px 0 0 0; font-size:0.8rem; border-radius:6px;">';
                d.eventos.forEach(function (ev) {
                    const evStatus = ev.status ? (typeof ev.status === 'object' ? ev.status.nome : ev.status) : 'Status';
                    const evReg = ev.registradoPor ? (typeof ev.registradoPor === 'object' ? ev.registradoPor.nome : ev.registradoPor) : '';
                    eventosHtml += `<li class="collection-item" style="padding:6px 10px;"><b>${evStatus}</b> ${evReg ? `<span class="grey-text">por ${evReg}</span>` : ''}</li>`;
                });
                eventosHtml += '</ul></div>';
            }

            let html = `
                ${foto}
                <div class="left-align" style="background:#f5f5f5; padding:15px; border-radius:8px;">
                    <p style="margin:4px 0;"><b>Identificador / Rastreio:</b> ${d.identificador ? `<span class="badge blue lighten-4 blue-text text-darken-3 font-weight-bold" style="float:none; padding:2px 8px; border-radius:4px;"><i class="material-icons tiny">qr_code</i> ${d.identificador}</span>` : 'N/A'}</p>
                    ${d.protocolo ? `<p style="margin:4px 0;"><b>Protocolo VDS:</b> #${d.protocolo}</p>` : ''}
                    <p style="margin:4px 0;"><b>Descrição:</b> ${d.descricao || 'N/A'}</p>
                    <p style="margin:4px 0;"><b>Destinatário:</b> ${d.destinoNome || d.destinatario || 'Morador'}</p>
                    <p style="margin:4px 0;"><b>Data / Hora Chegada:</b> ${d.dthoraFormatada || d.dthora || 'N/A'}</p>
                    <p style="margin:4px 0;"><b>Status:</b> ${isEntregue ? `<span class="badge-mini green white-text font-weight-bold">${statusTexto}</span>` : `<span class="badge-mini amber darken-2 white-text font-weight-bold">${statusTexto}</span>`}</p>
                    ${retiradaCard}
                    ${eventosHtml}
                </div>
            `;
            $('#conteudoModalEntrega').html(html);
        } else {
            $('#conteudoModalEntrega').html('<p class="red-text">Não foi possível carregar os detalhes da entrega.</p>');
        }
    }, 'json');
});

// Handler para extrair sugestões de multa de boletos com apresentação em modal para confirmação
$(document).on('click', '.btn-extrair-multas-boleto', function () {
    let $btn = $(this);
    let url = decodeURIComponent($btn.data('url'));
    let status = $btn.data('status');
    let vencimento = $btn.data('vencimento');

    let modalEl = $('#modalSugestoesMultaBoleto');
    let modal = M.Modal.getInstance(modalEl);
    
    $('#loadingSugestoesBoleto').removeClass('hide');
    $('#containerSugestoesBoleto').addClass('hide').html('');
    modal.open();

    let sugestoesMap = {};

    function addSugestao(s) {
        if (!s || !s.numero_ano) return;
        if (!sugestoesMap[s.numero_ano]) {
            sugestoesMap[s.numero_ano] = s;
            renderSugestoesModal();
        }
    }

    function renderSugestoesModal() {
        let items = Object.values(sugestoesMap);
        $('#loadingSugestoesBoleto').addClass('hide');
        $('#containerSugestoesBoleto').removeClass('hide');

        if (items.length === 0) {
            $('#containerSugestoesBoleto').html('<div class="center-align grey-text" style="padding:40px;"><i class="material-icons" style="font-size:4rem; opacity:0.3;">search_off</i><p>Nenhuma ocorrência de multa por notificação detectada na composição desta fatura.</p></div>');
            return;
        }

        let cardsHtml = '';
        items.forEach(s => {
            let btnAcao = s.ja_lancado ?
                `<span class="badge green white-text font-weight-bold" style="float:none; padding:6px 12px; border-radius:4px;">✓ Lançamento Confirmado</span>` :
                `<button type="button" class="btn waves-effect waves-light green darken-2 btn-confirmar-sugestao-multa" data-id="${s.numero_ano}" data-valor="${s.valor}" data-vencimento="${s.data_vencimento}" data-pagamento="${s.data_pagamento_sugerida || ''}">
                    <i class="material-icons left tiny">check_circle</i> Confirmar Lançamento
                </button>`;

            cardsHtml += `
                <div class="card-panel white z-depth-1" style="border-left: 5px solid #2e7d32; border-radius:8px; padding:16px; margin-bottom:15px;" data-id="${s.numero_ano}">
                    <div class="row valign-wrapper flex-responsive" style="margin-bottom:0;">
                        <div class="col s12 m8">
                            <span class="badge-mini red white-text" style="margin-bottom:4px;">MULTA DETECTADA</span>
                            <h6 style="font-weight:bold; margin:4px 0;" class="green-text text-darken-4">Notificação #${s.numero_ano}</h6>
                            <p style="margin:4px 0; font-size:0.9rem;" class="grey-text text-darken-3">${s.item_descricao || ('Multa Notificação #' + s.numero_ano)}</p>
                            <div style="font-size:0.85rem;" class="grey-text">
                                <span><b>Valor Extrato:</b> <b class="green-text text-darken-3">${s.valor_formatado || ('R$ ' + s.valor)}</b></span> | 
                                <span><b>Vencimento:</b> ${s.data_vencimento}</span>
                            </div>
                        </div>
                        <div class="col s12 m4 right-align">
                            ${btnAcao}
                        </div>
                    </div>
                </div>
            `;
        });

        $('#containerSugestoesBoleto').html(cardsHtml);
    }

    // A. Busca via API backend
    $.get(`metodo.php?metodo=extrairSugestoesBoleto&url=${encodeURIComponent(url)}&status=${encodeURIComponent(status)}&dtVencimento=${encodeURIComponent(vencimento)}`, function (res) {
        if (res && res.success && Array.isArray(res.sugestoes)) {
            res.sugestoes.forEach(addSugestao);
        }
        if (Object.keys(sugestoesMap).length === 0) {
            renderSugestoesModal();
        }
    }, 'json');

    // B. Parser dinâmico client-side no DOM via proxy fatura HTML
    fetch(`metodo.php?metodo=proxyFaturaHtml&url=${encodeURIComponent(url)}`)
        .then(response => response.text())
        .then(htmlText => {
            if (!htmlText || htmlText.length < 50) return;
            const parser = new DOMParser();
            const doc = parser.parseFromString(htmlText, 'text/html');

            const corpo = doc.querySelector('#corpoComposicao') || doc.body;
            const elements = corpo.querySelectorAll('tr, div, p, li');

            elements.forEach(el => {
                const text = el.textContent || '';
                const isMulta = /multa|infra[çc]|notifica[çc][ãa]o|not\b|penalidade|regimento|ri\b/i.test(text);
                const matchNum = text.match(/(\d+)\/(\d{2,4})/);
                const matchVal = text.match(/R\$\s*([\d\.,]+)/i);

                if (isMulta && matchNum && matchVal) {
                    const numero = matchNum[1];
                    const rawAno = matchNum[2];
                    const ano = rawAno.length === 2 ? '20' + rawAno : rawAno;
                    const valorCleanStr = matchVal[1].replace(/\./g, '').replace(',', '.');
                    const valorNum = parseFloat(valorCleanStr);

                    if (!isNaN(valorNum) && valorNum > 0) {
                        addSugestao({
                            numero: numero,
                            ano: ano,
                            numero_ano: `${numero}/${ano}`,
                            item_descricao: text.trim().replace(/\s+/g, ' '),
                            valor: valorNum,
                            valor_formatado: 'R$ ' + valorNum.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
                            boleto_status: status || 'Em Aberto',
                            data_vencimento: vencimento || new Date().toISOString().slice(0, 10),
                            data_pagamento_sugerida: vencimento || new Date().toISOString().slice(0, 10),
                            ja_lancado: false
                        });
                    }
                }
            });
            renderSugestoesModal();
        })
        .catch(err => {
            console.error('Erro na extração client-side:', err);
            renderSugestoesModal();
        });
});



window.renderHistoryPagination = function (currentPage, totalPages) {
    if (totalPages <= 1) {
        $('#historyPagination').html('');
        return;
    }

    let paginationHtml = '<ul class="pagination">';
    paginationHtml += `<li class="${currentPage === 1 ? 'disabled' : 'waves-effect'}"><a href="#!" onclick="${currentPage === 1 ? '' : 'window.renderHistoryPage(' + (currentPage - 1) + ')'}"><i class="material-icons">chevron_left</i></a></li>`;

    for (let i = 1; i <= totalPages; i++) {
        paginationHtml += `<li class="${i === currentPage ? 'active blue' : 'waves-effect'}"><a href="#!" onclick="window.renderHistoryPage(${i})">${i}</a></li>`;
    }

    paginationHtml += `<li class="${currentPage === totalPages ? 'disabled' : 'waves-effect'}"><a href="#!" onclick="${currentPage === totalPages ? '' : 'window.renderHistoryPage(' + (currentPage + 1) + ')'}"><i class="material-icons">chevron_right</i></a></li>`;
    paginationHtml += '</ul>';

    $('#historyPagination').html(paginationHtml);
}


function jsonToTable(jsonData) {
    // console.log(jsonData);
    const missingValueReplacement = '';
    var tableHtml = '<table class="centered striped case-headers">';

    // Cabeçalho da tabela
    tableHtml += '<thead><tr>';
    tableHtml += '<th>Seq.</th>';
    for (var key in jsonData[0]) {
        tableHtml += '<th>' + key + '</th>';
    }
    tableHtml += '</tr></thead>';

    // Corpo da tabela
    tableHtml += '<tbody>';
    for (var i = 0; i < jsonData.length; i++) {
        let rec = jsonData[i].numero_ano_virtual;
        tableHtml += '<tr class="recurso" rec="' + rec + '">';
        tableHtml += '<td>' + (i + 1) + '</td>';
        for (var key in jsonData[i]) {
            let valor = jsonData[i][key] === null ? missingValueReplacement : jsonData[i][key];
            tableHtml += '<td>' + valor + '</td>';
        }
        tableHtml += '</tr>';
    }
    tableHtml += '</tbody>';

    tableHtml += '</table>';
    return tableHtml;
}

function ajustaValores(data) {
    console.log(data);
    let bloco = $("#bloco");
    let unidade = $("#unidade");
    let titulo = $("#titulo");

    bloco.val(data.torre);
    unidade.val(data.unidade);
    titulo.val(data.assunto);
    M.FormSelect.init(document.querySelector("#bloco"));
}

// Alterna zoom inline de imagem estilo feed (cresce dentro do próprio container)
function toggleImageFeed(imgEl) {
    if (!imgEl) return;
    var $img = $(imgEl);
    var isExpanded = $img.hasClass('img-feed-expanded');

    if (isExpanded) {
        // Fechar / Retornar ao modo lado a lado
        $img.removeClass('img-feed-expanded');
        
        // Remove dos containers pais que foram expandidos
        var $parent = $img.parent();
        $parent.removeClass('img-feed-parent-expanded');
        $img.parents('.img-feed-parent-expanded').removeClass('img-feed-parent-expanded');
        $img.parents('.img-feed-grid-expanded').removeClass('img-feed-grid-expanded');
    } else {
        // Abrir / Modo Feed
        $img.addClass('img-feed-expanded');

        // 1. Container pai direto (remove limites de max-width / height)
        var $parent = $img.parent();
        $parent.addClass('img-feed-parent-expanded');

        // 2. Se estiver dentro de flex com wrap (miniaturas lado a lado)
        var $flexContainer = $img.closest('div[style*="flex-wrap"], .diligencia-anexos, .comentario-anexos');
        if ($flexContainer.length) {
            var $flexItem = $flexContainer.children().filter(function() {
                return $(this).is($img) || $(this).has($img).length > 0;
            });
            if ($flexItem.length) {
                $flexItem.addClass('img-feed-parent-expanded');
            }
        }

        // 3. Se estiver dentro de um card em CSS grid (galeria de anexos)
        var $gridContainer = $img.closest('div[style*="grid-template-columns"], div[style*="display: grid"], div[style*="display:grid"]');
        if ($gridContainer.length) {
            var $gridItem = $gridContainer.children().filter(function() {
                return $(this).has($img).length > 0;
            });
            if ($gridItem.length) {
                $gridItem.addClass('img-feed-grid-expanded');
            }
        }
    }
}

// Inicializa o comportamento de zoom inline estilo feed nas imagens
function initMaterialboxed(selector) {
    var $target = selector ? $(selector) : $('.materialboxed, .img-feed-toggle');
    $target.each(function() {
        var el = this;
        var $el = $(el);
        $el.addClass('img-feed-toggle');
        // Remove qualquer listener antigo do Materialize caso presente
        $el.off('click.materialbox');
        if (window.M && M.Materialbox) {
            var instance = M.Materialbox.getInstance(el);
            if (instance && typeof instance.destroy === 'function') {
                try { instance.destroy(); } catch (err) {}
            }
        }
    });
}

// Listener delegado global de clique para zoom estilo feed
$(document).off('click.imgFeedToggle').on('click.imgFeedToggle', '.img-feed-toggle, .materialboxed', function(e) {
    e.preventDefault();
    e.stopPropagation();
    if (e.stopImmediatePropagation) {
        e.stopImmediatePropagation();
    }
    toggleImageFeed(this);
});

// Suporte para fechar imagens expandidas com a tecla ESC
$(document).off('keydown.imgFeedEsc').on('keydown.imgFeedEsc', function(e) {
    if (e.key === 'Escape' || e.keyCode === 27) {
        var $expanded = $('.img-feed-expanded');
        if ($expanded.length) {
            $expanded.each(function() {
                toggleImageFeed(this);
            });
        }
    }
});

// Renderiza uma linha de sugestão de multa evitando duplicatas
function renderSingleSuggestionRow(s) {
    if (!s || !s.numero_ano) return;
    const rowId = `sug-row-${s.numero_ano.replace(/[^a-zA-Z0-9]/g, '-')}`;
    if ($(`#${rowId}`).length > 0) return;

    const statusBoleto = s.boleto_status || 'N/A';
    let statusBadge = 'blue';
    if (statusBoleto.toLowerCase().includes('liquidado') || statusBoleto.toLowerCase().includes('pago')) {
        statusBadge = 'green';
    } else if (statusBoleto.toLowerCase().includes('aberto') || statusBoleto.toLowerCase().includes('vencido')) {
        statusBadge = 'red';
    }

    const dtVencFmt = s.data_vencimento ? moment(s.data_vencimento).format('DD/MM/YYYY') : '-';
    
    let btnAcao = '';
    if (s.ja_lancado) {
        btnAcao = `<span class="badge green white-text" style="border-radius:4px; padding:4px 10px; font-weight:bold;">✓ Já Lançado</span>`;
    } else {
        btnAcao = `<button type="button" class="btn-small green waves-effect waves-light btn-confirmar-sugestao-multa" 
                    data-id="${s.numero_ano}" 
                    data-valor="${s.valor}" 
                    data-vencimento="${s.data_vencimento}" 
                    data-pagamento="${s.data_pagamento_sugerida || ''}">
                        <i class="material-icons left" style="font-size:1.1rem; margin-right:4px;">check_circle</i> Confirmar Lançamento
                   </button>`;
    }

    const html = `
        <tr id="${rowId}">
            <td><b class="teal-text text-darken-2" style="font-size:1.05rem;">#${s.numero_ano}</b></td>
            <td class="left-align" style="font-size:0.85rem;">${s.item_descricao}</td>
            <td><b class="green-text text-darken-3" style="font-size:1.05rem;">${s.valor_formatado}</b></td>
            <td>${dtVencFmt}</td>
            <td><span class="badge ${statusBadge} white-text" style="border-radius:4px;">${statusBoleto}</span></td>
            <td>${btnAcao}</td>
        </tr>
    `;
    $('#boletos-sugestoes-tbody').append(html);
    $('#boletos-sugestoes-container').removeClass('hide');
}




// Manipulador do modal de inspeção de boletos da unidade
$(document).on('click', '.btn-inspecionar-boletos', function (e) {
    e.preventDefault();
    const bloco = $(this).data('bloco') || '';
    const unidade = $(this).data('unidade') || '';
    const ano = $(this).data('ano') || new Date().getFullYear();

    $('#boletos-modal-subtitle').html(`<b>Unidade:</b> Bloco ${bloco} - Apt ${unidade} &nbsp;|&nbsp; <b>Ano:</b> ${ano}`);
    $('#boletos-loading').removeClass('hide');
    $('#boletos-empty').addClass('hide');
    $('#boletos-sugestoes-container').addClass('hide');
    $('#boletos-sugestoes-tbody').html('');
    $('#boletos-cards-container').html('').addClass('hide');

    const modalElem = $('#modal-inspecionar-boletos');
    const instance = M.Modal.getInstance(modalElem);
    if (instance) {
        instance.open();
    } else {
        modalElem.modal().modal('open');
    }

    $.ajax({
        url: `metodo.php?metodo=buscarBoletosUnidade&bloco=${encodeURIComponent(bloco)}&unidade=${encodeURIComponent(unidade)}&ano=${encodeURIComponent(ano)}`,
        method: 'GET',
        dataType: 'json',
        success: function (res) {
            $('#boletos-loading').addClass('hide');

            // 1. Renderizar Cards de Boletos imediatamente
            if (res && res.success && Array.isArray(res.data) && res.data.length > 0) {
                let cardsHtml = '';
                res.data.forEach(function (b) {
                    const statusStr = b.status || 'N/A';
                    let statusBadgeClass = 'blue';
                    if (statusStr.toLowerCase().includes('liquidado') || statusStr.toLowerCase().includes('pago')) {
                        statusBadgeClass = 'green';
                    } else if (statusStr.toLowerCase().includes('aberto') || statusStr.toLowerCase().includes('vencido')) {
                        statusBadgeClass = 'red';
                    }

                    const dtVenc = b.dtVencimento ? moment(b.dtVencimento).format('DD/MM/YYYY') : '-';
                    const valorNum = parseFloat(b.valor || 0);
                    const valorFmt = isNaN(valorNum) ? '-' : 'R$ ' + valorNum.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    const descStr = b.descricao || 'Taxa / Lançamento';

                    // Verificar se há indícios de Multa/RI na descrição
                    const isMultaRI = /multa|infra[çc]|regimento|ri\b|penalidade/i.test(descStr + ' ' + (b.msgReserva || ''));
                    const badgeMulta = isMultaRI ? `<span class="new badge red pulse" data-badge-caption="MULTA / RI" style="margin-left:5px"></span>` : '';

                    const btnLink = b.urlSegundaVia ? 
                        `<a href="${b.urlSegundaVia}" target="_blank" rel="noopener noreferrer" class="btn waves-effect waves-light teal" style="width:100%; margin-top:12px;">
                            <i class="material-icons left">open_in_new</i> Visualizar Boleto (2ª Via)
                         </a>` : 
                        `<button class="btn disabled" style="width:100%; margin-top:12px;">Link indisponível</button>`;

                    cardsHtml += `
                        <div class="col s12 m6 l4">
                            <div class="card hoverable z-depth-1" style="border-radius: 8px; border: 1px solid #e0e0e0; overflow:hidden;">
                                <div class="card-content" style="padding: 16px;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 8px;">
                                        <span class="badge ${statusBadgeClass} white-text" style="margin:0; border-radius:4px; font-weight:bold;">${statusStr}</span>
                                        ${badgeMulta}
                                    </div>
                                    <span class="card-title truncate" style="font-size: 1.1rem; font-weight: bold; margin-bottom: 8px;" title="${descStr}">${descStr}</span>
                                    <div style="font-size: 0.9rem; color: #555;">
                                        <div><i class="material-icons tiny">event</i> <b>Vencimento:</b> ${dtVenc}</div>
                                        <div><i class="material-icons tiny">attach_money</i> <b>Valor:</b> <span class="teal-text text-darken-2" style="font-size:1.1rem; font-weight:bold;">${valorFmt}</span></div>
                                        ${b.nomeSacado ? `<div class="truncate" style="font-size:0.8rem; margin-top:4px;" title="${b.nomeSacado}"><i class="material-icons tiny">person</i> ${b.nomeSacado}</div>` : ''}
                                    </div>
                                    ${btnLink}
                                </div>
                            </div>
                        </div>
                    `;
                });
                $('#boletos-cards-container').html(cardsHtml).removeClass('hide');

                // 2. Disparar verificações assíncronas em segundo plano para cada boleto que possui urlSegundaVia
                res.data.forEach(function (b) {
                    if (b.urlSegundaVia) {
                        // A. Verificação via backend API
                        $.ajax({
                            url: 'metodo.php?metodo=extrairSugestoesBoleto',
                            method: 'GET',
                            data: {
                                url: b.urlSegundaVia,
                                status: b.status || '',
                                dtVencimento: b.dtVencimento || ''
                            },
                            dataType: 'json',
                            success: function (sugRes) {
                                if (sugRes && sugRes.success && Array.isArray(sugRes.sugestoes) && sugRes.sugestoes.length > 0) {
                                    sugRes.sugestoes.forEach(function (s) {
                                        renderSingleSuggestionRow(s);
                                    });
                                }
                            }
                        });

                        // B. Verificação Dinâmica pelo DOMParser do Navegador (Client-side)
                        fetch(`metodo.php?metodo=proxyFaturaHtml&url=${encodeURIComponent(b.urlSegundaVia)}`)
                            .then(response => response.text())
                            .then(htmlText => {
                                if (!htmlText || htmlText.length < 50) return;
                                const parser = new DOMParser();
                                const doc = parser.parseFromString(htmlText, 'text/html');

                                const corpo = doc.querySelector('#corpoComposicao') || doc.body;
                                const elements = corpo.querySelectorAll('tr, div, p, li');

                                elements.forEach(el => {
                                    const text = el.textContent || '';
                                    // Filtro estrito: A linha DEVE conter termos de penalidade/multa para evitar falso-positivo em taxas mensais (ex: 08/2026)
                                    const isMulta = /multa|infra[çc]|notifica[çc][ãa]o|not\b|penalidade|regimento|ri\b/i.test(text);
                                    const matchNum = text.match(/(\d+)\/(\d{2,4})/);
                                    const matchVal = text.match(/R\$\s*([\d\.,]+)/i);

                                    if (isMulta && matchNum && matchVal) {
                                        const numero = matchNum[1];
                                        const rawAno = matchNum[2];
                                        const ano = rawAno.length === 2 ? '20' + rawAno : rawAno;
                                        const valorCleanStr = matchVal[1].replace(/\./g, '').replace(',', '.');
                                        const valorNum = parseFloat(valorCleanStr);

                                        if (!isNaN(valorNum) && valorNum > 0) {
                                            renderSingleSuggestionRow({
                                                numero: numero,
                                                ano: ano,
                                                numero_ano: `${numero}/${ano}`,
                                                item_descricao: text.trim().replace(/\s+/g, ' '),
                                                valor: valorNum,
                                                valor_formatado: 'R$ ' + valorNum.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
                                                boleto_status: b.status || 'Em Aberto',
                                                data_vencimento: b.dtVencimento || moment().format('YYYY-MM-DD'),
                                                data_pagamento_sugerida: b.dtVencimento || moment().format('YYYY-MM-DD'),
                                                ja_lancado: false
                                            });
                                        }
                                    }
                                });
                            })
                            .catch(err => console.error('Erro no parser dinâmico do navegador:', err));
                    }
                });
            } else {
                $('#boletos-empty').removeClass('hide');
            }
        },
        error: function () {
            $('#boletos-loading').addClass('hide');
            $('#boletos-empty').removeClass('hide').find('p').text('Erro ao conectar à API VDS para buscar boletos.');
        }
    });
});

// Confirmar sugestão automatizada de lançamento de multa
$(document).on('click', '.btn-confirmar-sugestao-multa', function (e) {
    e.preventDefault();
    const $btn = $(this);
    const id = $btn.data('id');
    const valor = $btn.data('valor');
    const dataVencimento = $btn.data('vencimento');
    const dataPagamento = $btn.data('pagamento') || '';

    $btn.prop('disabled', true).addClass('disabled').html('<i class="material-icons left">hourglass_empty</i> Lançando...');

    $.ajax({
        url: 'metodo.php?metodo=upsertMultaCobrada',
        method: 'POST',
        data: {
            id: id,
            valor: valor,
            data_vencimento: dataVencimento,
            data_pagamento: dataPagamento
        },
        success: function (response) {
            if (response === 'success') {
                M.toast({ html: `Multa <b>${id}</b> lançada com sucesso!`, classes: 'green rounded' });
                $btn.replaceWith('<span class="badge green white-text" style="border-radius:4px; padding:4px 10px; font-weight:bold;">✓ Lançamento Confirmado</span>');
                
                // Atualizar visualmente a linha na tabela principal se existir
                const $row = $(`tr[data-id="${id}"]`);
                if ($row.length > 0) {
                    $row.addClass('tr-multa-cobrada');
                }

                // Recarregar os dados do Toolset da Unidade se o formulário estiver ativo
                if ($('#unidade').val() && $('#bloco').val()) {
                    $('#buscaHistoricoUnidade').click();
                }
            } else {
                $btn.prop('disabled', false).removeClass('disabled').html('<i class="material-icons left">check_circle</i> Confirmar Lançamento');
                M.toast({ html: 'Erro ao lançar multa: ' + response, classes: 'red rounded' });
            }
        },
        error: function (xhr, status, error) {
            $btn.prop('disabled', false).removeClass('disabled').html('<i class="material-icons left">check_circle</i> Confirmar Lançamento');
            M.toast({ html: 'Erro de comunicação: ' + error, classes: 'red rounded' });
        }
    });
});

// Funções globais de exibição de detalhes de morador
window.lastMoradorDebugData = window.lastMoradorDebugData || null;
window.__debugCacheMoradoresDetalhados = window.__debugCacheMoradoresDetalhados || {};

window.abrirDetalhesMorador = window.abrirDetalhesMorador || function (moradorUuid, fallbackObj) {
    if (!moradorUuid) {
        if (typeof M !== 'undefined' && M.toast) {
            M.toast({ html: 'UUID do morador não informado.', classes: 'red rounded' });
        }
        return;
    }

    var loading = document.getElementById('detalheMoradorLoading');
    var conteudo = document.getElementById('detalheMoradorConteudo');
    var erro = document.getElementById('detalheMoradorErro');
    var msgErro = document.getElementById('detalheMoradorMsgErro');

    if (loading) { loading.classList.remove('hide'); }
    if (conteudo) { conteudo.classList.add('hide'); }
    if (erro) { erro.classList.add('hide'); }

    if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
        var iconeDebug = document.getElementById('detalheMoradorIconeDebug');
        if (iconeDebug) iconeDebug.classList.remove('hide');
    } else {
        var iconeDebug2 = document.getElementById('detalheMoradorIconeDebug');
        if (iconeDebug2) iconeDebug2.classList.add('hide');
    }

    var modal = document.getElementById('modalDetalhesMorador');
    if (modal && typeof M !== 'undefined' && M.Modal) {
        var inst = M.Modal.getInstance(modal) || M.Modal.init(modal);
        if (inst) inst.open();
    }

    $.get('metodo.php', { metodo: 'obterDetalhesMorador', uuid: moradorUuid }, function (res) {
        if (res && res.success && res.data) {
            var d = res.data;

            if (window.isDebugUser && typeof window.isDebugUser === 'function' && window.isDebugUser()) {
                window.lastMoradorDebugData = d;
                window.__debugCacheMoradoresDetalhados[moradorUuid] = d;
            }

            var nome = (d.pessoa && d.pessoa.nome) ? d.pessoa.nome : (fallbackObj && fallbackObj.nome ? fallbackObj.nome : 'Morador');
            var tituloEl = document.getElementById('detalheMoradorTitulo');
            if (tituloEl) tituloEl.textContent = nome;

            var statusAtivo = d.statusAtivo;
            if (typeof statusAtivo === 'undefined' || statusAtivo === null) {
                var sRaw = d.status;
                statusAtivo = (sRaw === 1 || sRaw === '1' || (typeof sRaw === 'string' && sRaw.trim() === '1'));
            }
            var statusEl = document.getElementById('detalheMoradorStatusBadge');
            if (statusEl) {
                statusEl.innerHTML = statusAtivo
                    ? '<span class="morador-status-badge morador-status-ativo"><i class="material-icons tiny">check_circle</i> Ativo</span>'
                    : '<span class="morador-status-badge morador-status-inativo"><i class="material-icons tiny">block</i> Inativo</span>';
            }

            var fotoHtml = '';
            var fotoUrl = (d.pessoa && d.pessoa.fotoUrlCompleta) ? d.pessoa.fotoUrlCompleta : null;
            if (fotoUrl) {
                fotoHtml = '<div class="detalhe-morador-foto-wrap"><img src="' + fotoUrl + '" alt="Foto do Morador" loading="lazy"></div>';
            } else {
                fotoHtml = '<div class="detalhe-morador-foto-wrap"><i class="material-icons cyan-text text-darken-2" style="font-size:4rem;">account_circle</i></div>';
            }
            var elFoto = document.getElementById('detalheMoradorFoto');
            if (elFoto) elFoto.innerHTML = fotoHtml;

            var elNome = document.getElementById('detalheMoradorNome');
            if (elNome) elNome.textContent = nome;

            var tipoNome = (d.tipo && d.tipo.nome) ? d.tipo.nome : (fallbackObj && fallbackObj.tipo ? fallbackObj.tipo : 'Morador');
            var grupoNome = (d.tipo && d.tipo.grupo && d.tipo.grupo.nome) ? d.tipo.grupo.nome : null;
            var tipoHtml = '<span class="badge-mini cyan darken-1 white-text" style="font-size:0.78rem;">' + tipoNome + '</span>';
            if (grupoNome) {
                tipoHtml += ' <span class="badge-mini cyan lighten-4 cyan-text text-darken-4" style="font-size:0.72rem;">' + grupoNome + '</span>';
            }
            var elTipo = document.getElementById('detalheMoradorTipo');
            if (elTipo) elTipo.innerHTML = tipoHtml;

            var matricula = d.matricula;
            var elMat = document.getElementById('detalheMoradorMatricula');
            if (elMat) {
                if (matricula && String(matricula).trim() !== '') {
                    elMat.innerHTML = '<i class="material-icons tiny" style="vertical-align:middle;">confirmation_number</i> Matrícula: <b>' + String(matricula).trim() + '</b>';
                } else {
                    elMat.textContent = '';
                }
            }

            var dtCad = d.dthoraFormatada || null;
            var elDt = document.getElementById('detalheMoradorDtCadastro');
            if (elDt) {
                elDt.innerHTML = dtCad
                    ? '<i class="material-icons tiny" style="vertical-align:middle;">event</i> Cadastrado em ' + dtCad
                    : '';
            }

            var uniHtml = '';
            if (d.unidade) {
                var blocoNome = (d.unidade.bloco && d.unidade.bloco.nome) ? d.unidade.bloco.nome : null;
                var uniNome = d.unidade.nome ? d.unidade.nome : null;
                var uniInad = (d.unidade.inadimplente === true);
                var uniLines = [];
                if (uniNome) uniLines.push('<div class="detalhe-morador-linha"><span class="lbl">Unidade:</span>' + uniNome + '</div>');
                if (blocoNome) uniLines.push('<div class="detalhe-morador-linha"><span class="lbl">Bloco:</span>' + blocoNome + '</div>');
                uniLines.push('<div class="detalhe-morador-linha"><span class="lbl">Inadimplente:</span>' +
                    (uniInad
                        ? '<span style="color:#b71c1c; font-weight:700;">SIM</span>'
                        : '<span style="color:#1b5e20; font-weight:600;">Não</span>') +
                    '</div>');
                uniHtml = uniLines.join('');
            }
            var elUni = document.getElementById('detalheMoradorUnidade');
            if (elUni) elUni.innerHTML = uniHtml;

            var pessHtml = '';
            if (d.pessoa) {
                var pLines = [];
                if (d.pessoa.nome) pLines.push('<div class="detalhe-morador-linha"><span class="lbl">Nome:</span>' + d.pessoa.nome + '</div>');
                if (d.pessoa.cpf) pLines.push('<div class="detalhe-morador-linha"><span class="lbl">CPF:</span>' + d.pessoa.cpf + '</div>');
                if (d.pessoa.rg) pLines.push('<div class="detalhe-morador-linha"><span class="lbl">RG:</span>' + d.pessoa.rg + '</div>');
                if (d.pessoa.dtNascimento) pLines.push('<div class="detalhe-morador-linha"><span class="lbl">Nascimento:</span>' + d.pessoa.dtNascimento + '</div>');
                if (d.pessoa.sexo) pLines.push('<div class="detalhe-morador-linha"><span class="lbl">Sexo:</span>' + d.pessoa.sexo + '</div>');
                pessHtml = pLines.join('');
            }
            var elPess = document.getElementById('detalheMoradorPessoa');
            if (elPess) elPess.innerHTML = pessHtml || '<span class="grey-text">Sem dados pessoais cadastrados</span>';

            var contHtml = '';
            if (d.pessoa) {
                var cLines = [];
                if (d.pessoa.email) cLines.push('<div class="detalhe-morador-linha"><span class="lbl">E-mail:</span><a href="mailto:' + d.pessoa.email + '">' + d.pessoa.email + '</a></div>');
                if (d.pessoa.telCelular) cLines.push('<div class="detalhe-morador-linha"><span class="lbl">Celular:</span>' + d.pessoa.telCelular + '</div>');
                if (d.pessoa.telFixo) cLines.push('<div class="detalhe-morador-linha"><span class="lbl">Fixo:</span>' + d.pessoa.telFixo + '</div>');
                if (d.pessoa.telTrabalho) cLines.push('<div class="detalhe-morador-linha"><span class="lbl">Trabalho:</span>' + d.pessoa.telTrabalho + '</div>');
                contHtml = cLines.join('');
            }
            var elCont = document.getElementById('detalheMoradorContato');
            if (elCont) elCont.innerHTML = contHtml || '<span class="grey-text">Sem dados de contato cadastrados</span>';

            var endHtml = '';
            if (d.pessoa && d.pessoa.endereco) {
                var eObj = d.pessoa.endereco;
                var eLines = [];
                var logr = eObj.logradouro || '';
                var num = eObj.numero || '';
                var comp = eObj.complemento || '';
                var bair = eObj.bairro || '';
                var cid = eObj.cidade || '';
                var uf = eObj.uf || '';
                var cep = eObj.cep || '';
                if (logr) eLines.push('<div class="detalhe-morador-linha"><span class="lbl">Logradouro:</span>' + logr + (num ? (', ' + num) : '') + (comp ? (' - ' + comp) : '') + '</div>');
                if (bair) eLines.push('<div class="detalhe-morador-linha"><span class="lbl">Bairro:</span>' + bair + '</div>');
                if (cid || uf) eLines.push('<div class="detalhe-morador-linha"><span class="lbl">Cidade/UF:</span>' + (cid || '') + (uf ? ('/' + uf) : '') + '</div>');
                if (cep) eLines.push('<div class="detalhe-morador-linha"><span class="lbl">CEP:</span>' + cep + '</div>');
                endHtml = eLines.join('');
            }
            var elEnd = document.getElementById('detalheMoradorEndereco');
            if (elEnd) elEnd.innerHTML = endHtml || '<span class="grey-text">Sem endereço externo cadastrado</span>';

            var audLines = [];
            if (d.registradoPor) {
                var rp = d.registradoPor;
                var who = (rp.pessoa && rp.pessoa.nome) ? rp.pessoa.nome : (rp.nome || 'Sistema');
                var fotoRp = rp.fotoUrlCompleta ? '<img src="' + rp.fotoUrlCompleta + '" style="width:22px; height:22px; border-radius:50%; vertical-align:middle; margin-right:4px; object-fit:cover;">' : '<i class="material-icons tiny" style="vertical-align:middle;">perm_identity</i>';
                audLines.push('<span>' + fotoRp + ' Registrado por <b>' + who + '</b></span>');
            }
            if (d.dthoraFormatada) {
                audLines.push('<span><i class="material-icons tiny" style="vertical-align:middle;">schedule</i> em ' + d.dthoraFormatada + '</span>');
            }
            var elAud = document.getElementById('detalheMoradorAuditoria');
            if (elAud) elAud.innerHTML = audLines.join(' <span style="opacity:0.4;">|</span> ');

            if (loading) loading.classList.add('hide');
            if (conteudo) conteudo.classList.remove('hide');
        } else {
            if (loading) loading.classList.add('hide');
            if (erro) erro.classList.remove('hide');
            if (msgErro) msgErro.textContent = (res && res.message) ? res.message : 'Erro ao obter dados do morador.';
        }
    }).fail(function () {
        if (loading) loading.classList.add('hide');
        if (erro) erro.classList.remove('hide');
        if (msgErro) msgErro.textContent = 'Erro de comunicação ao carregar detalhes do morador.';
    });
};