# kfactorydesk の計画ソルバー（OR-Tools）。docker build -t kfactorydesk-solver solver && docker run -d -p 127.0.0.1:18413:18413 -e SOLVER_HOST=0.0.0.0 -e SOLVER_TOKEN=… kfactorydesk-solver
FROM python:3.12-slim
WORKDIR /srv
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY model.py server.py ./
ENV SOLVER_HOST=0.0.0.0 SOLVER_PORT=18413
EXPOSE 18413
CMD ["python", "server.py"]
