<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin: 0; padding: 0; background-color: #f4f4f4; font-family: 'Segoe UI', Arial, sans-serif;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #f4f4f4; padding: 30px 0;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <tr>
                        <td align="center" style="padding: 28px 40px 24px; border-bottom: 1px solid #ebebeb;">
                            <img src="https://sgb.app.ic.ufba.br/assets/pgcomp_1.png" alt="PGCOMP UFBA" width="120"
                                 style="display: block; width: 120px; height: auto; border: 0;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 40px 40px 30px;">
                            <h2 style="margin: 0 0 16px; color: #1a3a5c; font-size: 22px;">{{ $request['type_label'] }}</h2>
                            <p style="margin: 0 0 12px; color: #444444; font-size: 15px; line-height: 1.6;">
                                <strong>Discente:</strong> {{ $request['student_name'] }}<br>
                                <strong>Orientador:</strong> {{ $request['advisor'] }}
                                @if ($request['co_advisor'])<br><strong>Coorientador:</strong> {{ $request['co_advisor'] }}@endif
                            </p>
                            <p style="margin: 0 0 12px; color: #444444; font-size: 15px; line-height: 1.6;">
                                <strong>Título:</strong> {{ $request['title'] }}<br>
                                <strong>Data e horário previstos:</strong> {{ $request['date'] }} {{ $request['time'] }}
                            </p>
                            <p style="margin: 0 0 12px; color: #444444; font-size: 15px; line-height: 1.6;"><strong>Banca</strong></p>
                            <ul style="margin: 0 0 12px; padding-left: 20px; color: #444444; font-size: 15px; line-height: 1.6;">
                                @foreach ($request['members'] as $member)
                                    <li>{{ $member['label'] }}: {{ $member['name'] }}@if ($member['affiliation']) ({{ $member['affiliation'] }})@endif</li>
                                @endforeach
                            </ul>
                            <p style="margin: 0 0 12px; color: #444444; font-size: 15px; line-height: 1.6;"><strong>Resumo:</strong> {{ $request['abstract'] }}</p>
                            <p style="margin: 0 0 12px; color: #444444; font-size: 15px; line-height: 1.6;"><strong>Palavras-chave:</strong> {{ $request['keywords'] }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 20px 40px; border-top: 1px solid #e5e7eb; background-color: #f9fafb;">
                            <p style="margin: 0; color: #9ca3af; font-size: 12px; text-align: center;">
                                Programa de Pós-Graduação em Ciência da Computação &mdash; UFBA<br>
                                Este é um e-mail automático, não responda a esta mensagem.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
