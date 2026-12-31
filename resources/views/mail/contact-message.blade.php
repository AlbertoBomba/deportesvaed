<div>
    <h1>Nueva consulta desde la web de VAED</h1>
    <p><strong>Nombre:</strong> {{ $name }}</p>
    <p><strong>Correo:</strong> {{ $email }}</p>
    <p><strong>Solicita newsletter:</strong> {{ $newsletter ? 'Sí' : 'No' }}</p>
    <p style="white-space: pre-wrap">{{ $messageBody }}</p>
    <p>Puedes responder a este correo para contactar directamente con el remitente.</p>
</div>
